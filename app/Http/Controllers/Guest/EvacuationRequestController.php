<?php

namespace App\Http\Controllers\Guest;

use App\Http\Controllers\Controller;
use App\Http\Requests\Guest\StoreEvacuationRequestRequest;
use App\Models\EvacuationCenter;
use App\Models\EvacuationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;
use SweetAlert2\Laravel\Swal;

class EvacuationRequestController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $evacuationCenters = EvacuationCenter::query()
            ->with('municipality')
            ->orderByRaw("CASE WHEN status = 'Open' THEN 0 ELSE 1 END")
            ->orderBy('center_name')
            ->get()
            ->map(fn (EvacuationCenter $center) => [
                'id' => $center->id,
                'center_name' => $center->center_name,
                'address' => $center->address,
                'municipality_id' => $center->municipality_id,
                'municipality_name' => $center->municipality?->municipality_name ?? 'N/A',
                'capacity' => (int) $center->capacity,
                'current_occupancy' => (int) $center->current_occupancy,
                'available_slots' => max((int) $center->capacity - (int) $center->current_occupancy, 0),
                'status' => $center->status,
                'paid_rate' => (float) ($center->paid_rate ?? 250.00),
            ])
            ->values()
            ->all();

        $requests = EvacuationRequest::query()
            ->with(['evacuationCenter.municipality', 'reviewer'])
            ->where('user_id', $user->id)
            ->latest()
            ->get()
            ->map(fn (EvacuationRequest $item) => [
                'id' => $item->id,
                'reference_code' => $item->reference_code,
                'evacuation_center_id' => $item->evacuation_center_id,
                'center_name' => $item->evacuationCenter?->center_name ?? 'N/A',
                'center_address' => $item->evacuationCenter?->address ?? 'N/A',
                'municipality_name' => $item->evacuationCenter?->municipality?->municipality_name ?? 'N/A',
                'request_type' => $item->request_type,
                'evacuee_count' => (int) $item->evacuee_count,
                'contact_number' => $item->contact_number,
                'check_in_date' => $item->check_in_date?->format('M d, Y h:i A'),
                'special_needs' => $item->special_needs,
                'unit_fee' => (float) $item->unit_fee,
                'total_amount' => (float) $item->total_amount,
                'payment_method' => $item->payment_method,
                'payment_reference' => $item->payment_reference,
                'payment_proof' => $item->payment_proof,
                'payment_status' => $item->payment_status,
                'status' => $item->status,
                'admin_remarks' => $item->admin_remarks,
                'reviewer_name' => $item->reviewer?->name,
                'reviewed_at' => $item->reviewed_at?->format('M d, Y h:i A'),
                'created_at' => $item->created_at?->format('M d, Y h:i A') ?? 'N/A',
            ])
            ->values()
            ->all();

        $stats = [
            'total' => count($requests),
            'pending' => collect($requests)->where('status', EvacuationRequest::STATUS_PENDING)->count(),
            'approved' => collect($requests)->where('status', EvacuationRequest::STATUS_APPROVED)->count(),
            'paid_total' => (float) collect($requests)
                ->where('request_type', EvacuationRequest::TYPE_PAID)
                ->whereNotIn('status', [EvacuationRequest::STATUS_CANCELLED, EvacuationRequest::STATUS_REJECTED])
                ->sum('total_amount'),
        ];

        $preselectedCenterId = $request->query('center_id')
            ? (int) $request->query('center_id')
            : null;

        return Inertia::render('guest/evacuation-requests/Index', [
            'evacuationCenters' => $evacuationCenters,
            'requests' => $requests,
            'stats' => $stats,
            'preselectedCenterId' => $preselectedCenterId,
            'defaultContactNumber' => $user->contact_number ?? '',
        ]);
    }

    public function store(StoreEvacuationRequestRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $center = EvacuationCenter::findOrFail($validated['evacuation_center_id']);

        if ($center->status !== 'Open') {
            return back()
                ->withErrors(['evacuation_center_id' => 'This evacuation center is currently not open for new requests.'])
                ->withInput();
        }

        $availableSlots = max((int) $center->capacity - (int) $center->current_occupancy, 0);
        $evacueeCount = (int) $validated['evacuee_count'];

        if ($evacueeCount > $availableSlots) {
            return back()
                ->withErrors(['evacuee_count' => "Only {$availableSlots} slot(s) are currently available in {$center->center_name}."])
                ->withInput();
        }

        $isPaid = $validated['request_type'] === EvacuationRequest::TYPE_PAID;
        $unitFee = $isPaid
            ? ((float) $center->paid_rate > 0 ? (float) $center->paid_rate : 250.00)
            : 0.00;
        $totalAmount = $isPaid ? round($unitFee * $evacueeCount, 2) : 0.00;

        $paymentProofPath = null;
        if ($isPaid && $request->hasFile('payment_proof')) {
            $paymentProofPath = $this->uploadPaymentProof($request->file('payment_proof'));
        }

        $paymentStatus = EvacuationRequest::PAYMENT_NOT_REQUIRED;
        if ($isPaid) {
            $hasProofOrRef = ! empty($validated['payment_reference']) || $paymentProofPath !== null;
            $paymentStatus = $hasProofOrRef
                ? EvacuationRequest::PAYMENT_PENDING_VERIFICATION
                : EvacuationRequest::PAYMENT_UNPAID;
        }

        $evacuationRequest = EvacuationRequest::create([
            'reference_code' => EvacuationRequest::generateReferenceCode(),
            'user_id' => $request->user()->id,
            'evacuation_center_id' => $center->id,
            'request_type' => $validated['request_type'],
            'evacuee_count' => $evacueeCount,
            'contact_number' => $validated['contact_number'],
            'check_in_date' => $validated['check_in_date'] ?? null,
            'special_needs' => $validated['special_needs'] ?? null,
            'unit_fee' => $unitFee,
            'total_amount' => $totalAmount,
            'payment_method' => $isPaid ? ($validated['payment_method'] ?? 'Cash') : null,
            'payment_reference' => $isPaid ? ($validated['payment_reference'] ?? null) : null,
            'payment_proof' => $paymentProofPath,
            'payment_status' => $paymentStatus,
            'status' => EvacuationRequest::STATUS_PENDING,
        ]);

        Swal::success([
            'title' => 'Shelter Request Submitted!',
            'text' => "Reference {$evacuationRequest->reference_code} is now pending PDRRMO review.",
        ]);

        return redirect()->route('guest.evacuation-requests.index');
    }

    public function cancel(Request $request, EvacuationRequest $evacuationRequest): RedirectResponse
    {
        if ($evacuationRequest->user_id !== $request->user()->id) {
            abort(403, 'Unauthorized.');
        }

        if (! in_array($evacuationRequest->status, [
            EvacuationRequest::STATUS_PENDING,
            EvacuationRequest::STATUS_APPROVED,
        ], true)) {
            Swal::error([
                'title' => 'Cannot Cancel Request',
                'text' => 'Only pending or approved shelter requests can be cancelled.',
            ]);

            return redirect()->route('guest.evacuation-requests.index');
        }

        DB::transaction(function () use ($evacuationRequest) {
            $lockedRequest = EvacuationRequest::lockForUpdate()->findOrFail($evacuationRequest->id);

            if ($lockedRequest->status === EvacuationRequest::STATUS_APPROVED) {
                $center = EvacuationCenter::lockForUpdate()->find($lockedRequest->evacuation_center_id);
                if ($center) {
                    $center->current_occupancy = max((int) $center->current_occupancy - (int) $lockedRequest->evacuee_count, 0);
                    if ($center->status === 'Full' && $center->current_occupancy < $center->capacity) {
                        $center->status = 'Open';
                    }
                    $center->save();
                }
            }

            $lockedRequest->update([
                'status' => EvacuationRequest::STATUS_CANCELLED,
            ]);
        });

        Swal::success([
            'title' => 'Request Cancelled',
            'text' => "Your shelter request ({$evacuationRequest->reference_code}) has been cancelled.",
        ]);

        return redirect()->route('guest.evacuation-requests.index');
    }

    private function uploadPaymentProof(UploadedFile $file): string
    {
        $directory = public_path('uploads/payment-proofs');

        if (! File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $filename = uniqid('pay_', true).'.'.$file->getClientOriginalExtension();
        $file->move($directory, $filename);

        return '/uploads/payment-proofs/'.$filename;
    }
}
