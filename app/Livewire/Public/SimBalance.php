<?php

namespace App\Livewire\Public;

use App\Services\SimBalanceLookupService;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Public "check your package balance" page (no login), shareable for marketing: our own form, answered through our
 * server (SimBalanceLookupService), a "buy a package" WhatsApp button and a dealer login link.
 */
class SimBalance extends Component
{
    public string $code = '';

    /** Only our four values: package, total_mb, remaining_mb, days */
    #[Locked]
    public ?array $result = null;

    #[Locked]
    public string $error = '';

    public function check(SimBalanceLookupService $lookup): void
    {
        $this->result = null;
        $this->error = '';

        $code = preg_replace('/\s+/', '', $this->code);
        if (!preg_match('/^[A-Za-z0-9_-]{4,40}$/', $code)) {
            $this->error = __('messages.sim_public_code_invalid');
            return;
        }

        $key = 'sim-balance:' . request()->ip();
        if (RateLimiter::tooManyAttempts($key, SimBalanceLookupService::PER_MINUTE)) {
            $this->error = __('messages.sim_public_too_many');
            return;
        }
        RateLimiter::hit($key, 60);

        $answer = $lookup->lookup($code);
        if ($answer['ok']) {
            unset($answer['ok']);
            $this->result = $answer;
        } else {
            $this->error = __($answer['error'] === 'not_found' ? 'messages.sim_public_not_found' : 'messages.sim_public_unavailable');
        }
    }

    public function render()
    {
        return view('livewire.public.sim-balance')->layout('layouts.public');
    }
}
