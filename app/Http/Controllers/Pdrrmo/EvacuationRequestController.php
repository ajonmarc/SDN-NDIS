<?php

namespace App\Http\Controllers\Pdrrmo;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pdrrmo\UpdateEvacuationRequestRequest;
use App\Models\EvacuationCenter;
use App\Models\EvacuationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;
use SweetAlert2\Laravel\Swal;

class EvacuationRequestController extends Controller
{
    public function index(): Response
    {
        $stats = [
            'total' => EvacuationRequest::count(),
            'pending' => EvacuationRequest::where('status', EvacuationRequest::STATUS_PENDING)->count(),
            'approved' => EvacuationRequest::where('status', EvacuationRequest::STATUS_APPROVED)->count(),
            'free_count' => EvacuationRequest::where('request_type', EvacuationRequest::TYPE_FREE)->count(),
            'paid_count' => EvacuationRequest::where('request_type', EvacuationRequest::TYPE_PAID)->count(),
            'paid_verified_total' => (float) EvacuationRequest::where('request_type', EvacuationRequest::TYPE_PAID)
                ->where('payment_status', EvacuationRequest::PAYMENT_VERIFIED)
                ->sum('total_amount'),
        ];

        return Inertia::render('pdrrmo/evacuation-requests/Index', [
            'stats' => $stats,
        ]);
    }

    public function getData(Request $request): JsonResponse
    {
        $query = EvacuationRequest::query()
            ->with(['user', 'evacuationCenter.municipality', 'reviewer']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('reference_code', 'like', "%{$search}%")
                    ->orWhere('request_type', 'like', "%{$search}%")
                    ->orWhere('status', 'like', "%{$search}%")
                    ->orWhere('payment_status', 'like', "%{$search}%")
                    ->orWhere('payment_method', 'like', "%{$search}%")
                    ->orWhere('payment_reference', 'like', "%{$search}%")
                    ->orWhere('contact_number', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhereHas('evacuationCenter', function ($cq) use ($search) {
                        $cq->where('center_name', 'like', "%{$search}%")
                            ->orWhereHas('municipality', function ($mq) use ($search) {
                                $mq->where('municipality_name', 'like', "%{$search}%");
                            });
                    });
            });
        }

        if ($status = $request->input('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        if ($requestType = $request->input('request_type')) {
            if ($requestType !== 'all') {
                $query->where('request_type', $requestType);
            }
        }

        $allowedSorts = ['id', 'reference_code', 'request_type', 'evacuee_count', 'total_amount', 'status', 'payment_status', 'created_at'];
        $sort = $request->input('sort');

        if ($sort && in_array($sort, $allowedSorts, true)) {
            $order = $request->input('order', 'asc');
            if (! in_array($order, ['asc', 'desc'], true)) {
                $order = 'asc';
            }
            $query->orderBy($sort, $order);
        } else {
            $query->orderByRaw("CASE WHEN status = 'Pending' THEN 0 ELSE 1 END")
                ->latest();
        }

        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        return response()->json(
            $query
                ->paginate($perPage)
                ->through(function (EvacuationRequest $item) {
                    $center = $item->evacuationCenter;

                    return [
                        'id' => $item->id,
                        'reference_code' => $item->reference_code,
                        'guest_name' => $item->user?->name ?? 'Unknown Guest',
                        'guest_email' => $item->user?->email ?? 'N/A',
                        'contact_number' => $item->contact_number,
                        'evacuation_center_id' => $item->evacuation_center_id,
                        'center_name' => $center?->center_name ?? 'N/A',
                        'municipality_name' => $center?->municipality?->municipality_name ?? 'N/A',
                        'center_capacity' => (int) ($center?->capacity ?? 0),
                        'center_occupancy' => (int) ($center?->current_occupancy ?? 0),
                        'center_available_slots' => $center
                            ? max((int) $center->capacity - (int) $center->current_occupancy, 0)
                            : 0,
                        'center_status' => $center?->status ?? 'N/A',
                        'request_type' => $item->request_type,
                        'evacuee_count' => (int) $item->evacuee_count,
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
                    ];
                })
        );
    }

    public function update(UpdateEvacuationRequestRequest $request, EvacuationRequest $evacuationRequest): RedirectResponse
    {
        $validated = $request->validated();
        $newStatus = $validated['status'];

        $errorMessage = null;

        DB::transaction(function () use ($request, $evacuationRequest, $validated, $newStatus, &$errorMessage) {
            $lockedRequest = EvacuationRequest::lockForUpdate()->findOrFail($evacuationRequest->id);
            $center = EvacuationCenter::lockForUpdate()->find($lockedRequest->evacuation_center_id);

            $wasApproved = $lockedRequest->status === EvacuationRequest::STATUS_APPROVED;
            $willBeApproved = $newStatus === EvacuationRequest::STATUS_APPROVED;

            if ($center) {
                if (! $wasApproved && $willBeApproved) {
                    $availableSlots = max((int) $center->capacity - (int) $center->current_occupancy, 0);
                    if ((int) $lockedRequest->evacuee_count > $availableSlots) {
                        $errorMessage = "Insufficient capacity in {$center->center_name}. Only {$availableSlots} slot(s) remaining.";

                        return;
                    }

                    $center->current_occupancy = (int) $center->current_occupancy + (int) $lockedRequest->evacuee_count;
                    if ($center->current_occupancy >= $center->capacity) {
                        $center->status = 'Full';
                    }
                    $center->save();
                } elseif ($wasApproved && ! $willBeApproved) {
                    $center->current_occupancy = max((int) $center->current_occupancy - (int) $lockedRequest->evacuee_count, 0);
                    if ($center->status === 'Full' && $center->current_occupancy < $center->capacity) {
                        $center->status = 'Open';
                    }
                    $center->save();
                }
            }

            $paymentStatus = $lockedRequest->request_type === EvacuationRequest::TYPE_FREE
                ? EvacuationRequest::PAYMENT_NOT_REQUIRED
                : ($validated['payment_status'] ?? $lockedRequest->payment_status);

            $lockedRequest->update([
                'status' => $newStatus,
                'payment_status' => $paymentStatus,
                'admin_remarks' => $validated['admin_remarks'] ?? $lockedRequest->admin_remarks,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        });

        if ($errorMessage) {
            Swal::error([
                'title' => 'Cannot Approve Request',
                'text' => $errorMessage,
            ]);

            return redirect()->route('pdrrmo.evacuation-requests.index');
        }

        Swal::success([
            'title' => 'Shelter Request Updated!',
            'text' => "Request {$evacuationRequest->reference_code} is now marked as {$newStatus}.",
        ]);

        return redirect()->route('pdrrmo.evacuation-requests.index');
    }

    public function destroy(EvacuationRequest $evacuationRequest): RedirectResponse
    {
        $proofPath = $evacuationRequest->payment_proof;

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

            $lockedRequest->delete();
        });

        $this->deletePaymentProof($proofPath);

        Swal::success([
            'title' => 'Request Deleted!',
            'text' => 'Evacuation shelter request has been deleted.',
        ]);

        return redirect()->route('pdrrmo.evacuation-requests.index');
    }

    private function deletePaymentProof(?string $path): void
    {
        if (! $path || ! str_starts_with($path, '/uploads/payment-proofs/')) {
            return;
        }

        $fullPath = public_path(ltrim($path, '/'));

        if (File::exists($fullPath)) {
            File::delete($fullPath);
        }
    }
}
