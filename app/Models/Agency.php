<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A wholesaler's brand («وكالة»): his users see his name, logo and WhatsApp number instead of ours.
 * Prices, balances and orders stay ours. Entry link: /a/{slug}.
 */
class Agency extends Model
{
    protected $fillable = ['name', 'slug', 'owner_user_id', 'whatsapp', 'logo_path', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** The wholesaler who owns the agency and manages its users («إدارة مستخدميني») */
    public function owner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** The agency's users, without its owner */
    public function members(): HasMany
    {
        return $this->users()->when($this->owner_user_id, fn ($q) => $q->where('id', '!=', $this->owner_user_id));
    }

    /**
     * Said to a user of a disabled agency (or one disabled by its owner): who to contact, never «موقوف».
     * "هذا الحساب غير متاح حالياً. للاستفسار يُرجى التواصل مع محمد للاتصالات على +905551112233."
     */
    public function unavailableMessage(): string
    {
        return __('messages.agency_account_unavailable', ['agency' => $this->name, 'phone' => '+' . $this->whatsapp]);
    }

    /** "+90 539 206 54 97", "0539…" → "905392065497" (wa.me format); null when empty */
    public static function normalizeWhatsapp(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number);
        $digits = preg_replace('/^00/', '', $digits);
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = '9' . $digits;       // 05XXXXXXXXX → 905XXXXXXXXX
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '5')) {
            $digits = '90' . $digits;      // 5XXXXXXXXX → 905XXXXXXXXX
        }

        return $digits !== '' ? $digits : null;
    }

    public function link(): string
    {
        return url('/a/' . $this->slug);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? asset($this->logo_path) : null;
    }
}
