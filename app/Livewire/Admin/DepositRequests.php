<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\DepositRequest;
use Illuminate\Support\Facades\DB;

class DepositRequests extends Component
{
    use WithPagination;

    public $statusFilter = 'pending';

    public function updatingStatusFilter()
    {
        $this->resetPage();
    }

    /** Requests of an agency's users belong to that agency (it approves them from its own balance), never to us */
    protected function ours()
    {
        return DepositRequest::whereNull('agency_id');
    }

    public function approve($id)
    {
        $request = $this->ours()->findOrFail($id);
        
        if ($request->status === 'pending') {
            DB::transaction(function () use ($request) {
                $request->status = 'approved';
                $request->save();

                // Add balance to user
                $request->user->balance += $request->amount;
                $request->user->save();
            });

            session()->flash('success', 'تم قبول الطلب وإضافة الرصيد لحساب الزبون بنجاح.');
        }
    }

    public function reject($id)
    {
        $request = $this->ours()->findOrFail($id);
        
        if ($request->status === 'pending') {
            $request->status = 'rejected';
            $request->save();
            
            session()->flash('success', 'تم رفض الطلب.');
        }
    }

    public function render()
    {
        $requests = $this->ours()->with('user')
            ->when($this->statusFilter !== 'all', function($q) {
                $q->where('status', $this->statusFilter);
            })
            ->latest()
            ->paginate(15);

        return view('livewire.admin.deposit-requests', compact('requests'));
    }
}
