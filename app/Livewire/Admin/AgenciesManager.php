<?php

namespace App\Livewire\Admin;

use App\Models\Agency;
use App\Models\User;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * «الوكالات»: a wholesaler's name, WhatsApp number, logo and entry link. His users see them instead of ours;
 * prices, balances and orders stay ours.
 */
class AgenciesManager extends Component
{
    use WithFileUploads;

    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public string $slug = '';
    public string $whatsapp = '';
    // Username of the wholesaler who owns it and manages its users ('' = no owner yet)
    public string $ownerUsername = '';
    public bool $isActive = true;
    public $logo = null;
    public ?string $currentLogo = null;

    public function mount(): void
    {
        $this->authorizeManage();
    }

    protected function authorizeManage(): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('manage_users') || $user->hasRole('Super Admin')), 403);
    }

    public function create(): void
    {
        $this->authorizeManage();
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeManage();
        $agency = Agency::findOrFail($id);
        $this->resetForm();
        $this->editingId = $agency->id;
        $this->name = $agency->name;
        $this->slug = $agency->slug;
        $this->whatsapp = (string) $agency->whatsapp;
        $this->ownerUsername = (string) $agency->owner?->username;
        $this->isActive = $agency->is_active;
        $this->currentLogo = $agency->logoUrl();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorizeManage();

        // The link word: typed, or made from the name; latin letters, digits and dashes only
        $this->slug = Str::slug(trim($this->slug) !== '' ? $this->slug : $this->name);
        $this->whatsapp = (string) Agency::normalizeWhatsapp($this->whatsapp);

        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/', 'unique:agencies,slug' . ($this->editingId ? ',' . $this->editingId : '')],
            'whatsapp' => ['required', 'regex:/^\d{10,15}$/'],
            'logo' => ['nullable', 'image', 'max:2048'],
        ], [
            'slug.required' => __('messages.agency_slug_required'),
            'slug.regex' => __('messages.agency_slug_required'),
            'slug.unique' => __('messages.agency_slug_taken'),
            'whatsapp.required' => __('messages.agency_whatsapp_invalid'),
            'whatsapp.regex' => __('messages.agency_whatsapp_invalid'),
        ]);

        // The owner: an existing customer account, not owning or belonging to another agency (two levels only)
        $owner = null;
        $this->ownerUsername = trim($this->ownerUsername);
        if ($this->ownerUsername !== '') {
            $owner = User::where('username', $this->ownerUsername)->first();
            $problem = match (true) {
                !$owner => 'messages.agency_owner_not_found',
                $owner->hasAnyRole(['Super Admin', 'Agent']) => 'messages.agency_owner_is_staff',
                $owner->ownedAgency && $owner->ownedAgency->id !== $this->editingId => 'messages.agency_owner_has_agency',
                $owner->agency_id && $owner->agency_id !== $this->editingId => 'messages.agency_owner_in_other_agency',
                default => null,
            };
            if ($problem) {
                $this->addError('ownerUsername', __($problem));
                return;
            }
        }

        $data = ['name' => trim($this->name), 'slug' => $this->slug, 'whatsapp' => $this->whatsapp, 'is_active' => $this->isActive, 'owner_user_id' => $owner?->id];
        if ($this->logo) {
            $data['logo_path'] = 'storage/' . $this->logo->store('agencies', 'public');
        }

        $agency = Agency::updateOrCreate(['id' => $this->editingId], $data);
        // The owner sees his own brand too
        if ($owner && $owner->agency_id !== $agency->id) {
            $owner->forceFill(['agency_id' => $agency->id])->save();
        }

        $this->showForm = false;
        $this->resetForm();
        session()->flash('agency_success', __('messages.agency_saved'));
    }

    public function removeLogo(): void
    {
        $this->authorizeManage();
        if ($this->editingId) {
            Agency::whereKey($this->editingId)->update(['logo_path' => null]);
        }
        $this->currentLogo = null;
        $this->logo = null;
    }

    /** Stopped: its link and brand are off (its users see our brand again); nothing is deleted. */
    public function toggleActive(int $id): void
    {
        $this->authorizeManage();
        $agency = Agency::findOrFail($id);
        $agency->update(['is_active' => !$agency->is_active]);
    }

    public function cancel(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'slug', 'whatsapp', 'ownerUsername', 'isActive', 'logo', 'currentLogo']);
    }

    public function render()
    {
        return view('livewire.admin.agencies-manager', [
            'agencies' => Agency::with('owner')->withCount('users')->withSum('users', 'balance')->orderBy('name')->get(),
        ]);
    }
}
