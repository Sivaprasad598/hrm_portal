<?php

namespace AppModules\JoiningForms\Models;

use App\Models\BaseModel;
use App\Models\User;
use App\Traits\HasCompany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One person's joining form. What they typed holds Aadhaar, PAN and bank details, so it is stored encrypted. */
class JoiningForm extends BaseModel
{
    use HasCompany;

    protected $table = 'joining_forms';

    protected $guarded = ['id'];

    protected $hidden = ['token', 'token_hash', 'data'];

    protected $casts = [
        'data' => 'encrypted:array', 'expires_at' => 'datetime', 'sent_at' => 'datetime', 'opened_at' => 'datetime', 'saved_at' => 'datetime',
        'submitted_at' => 'datetime', 'returned_at' => 'datetime', 'rejected_at' => 'datetime', 'cancelled_at' => 'datetime', 'approved_at' => 'datetime',
    ];

    /** status => [label, badge colour] */
    public const STATUSES = [
        'submitted' => ['To check', 'warning'],
        'not_sent' => ['Link ready', 'secondary'],
        'sent' => ['Sent', 'info'],
        'opened' => ['Filling in', 'primary'],
        'returned' => ['Sent back', 'primary'],
        'approved' => ['Approved', 'success'],
        'rejected' => ['Rejected', 'dark'],
        'expired' => ['Expired', 'secondary'],
        'cancelled' => ['Cancelled', 'secondary'],
    ];

    public function files(): HasMany
    {
        return $this->hasMany(JoiningFormFile::class)->orderBy('id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withoutGlobalScopes();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withoutGlobalScopes();
    }

    public function status(): string
    {
        return match (true) {
            (bool) $this->approved_at => 'approved',
            (bool) $this->rejected_at => 'rejected',
            (bool) $this->cancelled_at => 'cancelled',
            (bool) $this->submitted_at => 'submitted',
            !$this->expires_at || $this->expires_at->isPast() => 'expired',
            (bool) $this->returned_at => 'returned',
            (bool) $this->opened_at => 'opened',
            (bool) $this->sent_at => 'sent',
            default => 'not_sent',
        };
    }

    /** The person can still fill it in. */
    public function isLive(): bool
    {
        return in_array($this->status(), ['not_sent', 'sent', 'opened', 'returned'], true);
    }
}
