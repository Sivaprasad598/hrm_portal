<?php

namespace AppModules\RecruitPlus\Models;

use App\Models\BaseModel;
use App\Models\Candidate;
use App\Models\JobPosition;
use App\Models\User;
use App\Traits\HasCompany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A personal link to the details form, emailed to a candidate (FormLinks service). Works once and until expires_at;
 * sending it again makes a new token, so the older email stops working.
 */
class FormLink extends BaseModel
{
    use HasCompany;

    protected $table = 'recruit_form_links';

    protected $guarded = ['id'];

    protected $hidden = ['token', 'token_hash'];

    protected $casts = [
        'expires_at' => 'datetime', 'sent_at' => 'datetime', 'opened_at' => 'datetime', 'submitted_at' => 'datetime', 'cancelled_at' => 'datetime',
        'differences' => 'array',
    ];

    public const STATUSES = [
        'not_sent' => ['Not emailed', 'danger'],
        'sent' => ['Sent', 'info'],
        'opened' => ['Opened', 'primary'],
        'submitted' => ['Submitted', 'success'],
        'expired' => ['Expired', 'secondary'],
        'cancelled' => ['Cancelled', 'dark'],
    ];

    public function position(): BelongsTo
    {
        return $this->belongsTo(JobPosition::class, 'job_position_id');
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class, 'candidate_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withoutGlobalScopes();
    }

    public function status(): string
    {
        return match (true) {
            (bool) $this->submitted_at => 'submitted',
            (bool) $this->cancelled_at => 'cancelled',
            !$this->expires_at || $this->expires_at->isPast() => 'expired',
            (bool) $this->opened_at => 'opened',
            (bool) $this->sent_at => 'sent',
            default => 'not_sent',
        };
    }

    /** The candidate can still use it. */
    public function isLive(): bool
    {
        return in_array($this->status(), ['not_sent', 'sent', 'opened'], true);
    }

    public function scopeInStatus($query, string $status)
    {
        if ($status === 'submitted') {
            return $query->whereNotNull('submitted_at');
        }

        $query->whereNull('submitted_at');

        if ($status === 'cancelled') {
            return $query->whereNotNull('cancelled_at');
        }

        $query->whereNull('cancelled_at');

        if ($status === 'expired') {
            return $query->where('expires_at', '<', now());
        }

        $query->where('expires_at', '>=', now());

        return match ($status) {
            'opened' => $query->whereNotNull('opened_at'),
            'sent' => $query->whereNull('opened_at')->whereNotNull('sent_at'),
            default => $query->whereNull('opened_at')->whereNull('sent_at'),
        };
    }
}
