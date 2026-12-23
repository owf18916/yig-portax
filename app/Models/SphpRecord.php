<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class SphpRecord extends Model
{
    use SoftDeletes;

    protected $table = 'sphp_records';

    protected $hidden = ['royalty_finding', 'service_finding', 'other_finding'];

    protected $fillable = [
        'tax_case_id',
        'sphp_number',
        'response_number',
        'response_date',
        'sphp_issue_date',
        'sphp_receipt_date',
        'tp_finding_total_amount',
        'non_tp_finding_total_amount',
        'other_finding_notes',
        'next_action',
        'next_action_due_date',
        'status_comment',
    ];

    protected $casts = [
        'response_date' => 'date',
        'tp_finding_total_amount' => 'decimal:2',
        'non_tp_finding_total_amount' => 'decimal:2',
        'sphp_issue_date' => 'date',
        'sphp_receipt_date' => 'date',
        'next_action_due_date' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    // Relationships
    public function taxCase(): BelongsTo
    {
        return $this->belongsTo(TaxCase::class);
    }
}
