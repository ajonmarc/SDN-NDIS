<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EvacuationRequest extends Model
{
    public const TYPE_FREE = 'Free';

    public const TYPE_PAID = 'Paid';

    public const STATUS_PENDING = 'Pending';

    public const STATUS_APPROVED = 'Approved';

    public const STATUS_REJECTED = 'Rejected';

    public const STATUS_CANCELLED = 'Cancelled';

    public const STATUS_COMPLETED = 'Completed';

    public const PAYMENT_NOT_REQUIRED = 'Not Required';

    public const PAYMENT_UNPAID = 'Unpaid';

    public const PAYMENT_PENDING_VERIFICATION = 'Pending Verification';

    public const PAYMENT_VERIFIED = 'Verified';

    public const PAYMENT_REFUNDED = 'Refunded';

    protected $fillable = [
        'reference_code',
        'user_id',
        'evacuation_center_id',
        'reviewed_by',
        'request_type',
        'evacuee_count',
        'contact_number',
        'check_in_date',
        'special_needs',
        'unit_fee',
        'total_amount',
        'payment_method',
        'payment_reference',
        'payment_proof',
        'payment_status',
        'status',
        'admin_remarks',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'evacuee_count' => 'integer',
            'unit_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'check_in_date' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public static function generateReferenceCode(): string
    {
        do {
            $code = 'EVQ-'.now()->format('Ymd').'-'.strtoupper(Str::random(4));
        } while (self::where('reference_code', $code)->exists());

        return $code;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function evacuationCenter(): BelongsTo
    {
        return $this->belongsTo(EvacuationCenter::class, 'evacuation_center_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
