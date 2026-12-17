<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAccessRequest;
use App\Services\MashpiaRoleMapper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminAccessRequestController extends Controller
{
    public function index()
    {
        return view('admin.admin-requests', [
            'pending' => AdminAccessRequest::with('user')->where('status', 'pending')->latest()->get(),
            'recent' => AdminAccessRequest::with(['user', 'decider'])->where('status', '!=', 'pending')->latest('decided_at')->limit(50)->get(),
        ]);
    }

    /** A person asks to become HQ admin. */
    public function store(Request $request, MashpiaRoleMapper $mapper)
    {
        $user = $request->user();
        if (! $mapper->canRequestAdmin($user)) {
            return back()->withErrors(['request' => "Your Mashpia role doesn't include asking for HQ admin."]);
        }
        if ($mapper->pendingRequest($user)) {
            return back()->with('status', 'Your request was already sent. The Owner will review it.');
        }

        AdminAccessRequest::create(['user_id' => $user->id, 'status' => 'pending']);

        return back()->with('status', 'Your request was sent. The Owner will review it.');
    }

    public function approve(Request $request, AdminAccessRequest $accessRequest)
    {
        if ($stop = $this->alreadyReviewed($accessRequest)) {
            return $stop;
        }
        $user = $accessRequest->user;
        $user->update(['role' => 'hq_admin', 'role_locked' => true]);
        $this->decide($request, $accessRequest, 'approved');

        return redirect()->route('admin.admin-requests')
            ->with('status', "{$user->email} is now an HQ admin.");
    }

    public function decline(Request $request, AdminAccessRequest $accessRequest)
    {
        if ($stop = $this->alreadyReviewed($accessRequest)) {
            return $stop;
        }
        $email = $accessRequest->user->email;
        $this->decide($request, $accessRequest, 'declined');

        return redirect()->route('admin.admin-requests')
            ->with('status', "Declined {$email}'s request.");
    }

    private function alreadyReviewed(AdminAccessRequest $accessRequest): ?RedirectResponse
    {
        if ($accessRequest->isPending()) {
            return null;
        }

        return back()->withErrors(['request' => 'That request was already reviewed.']);
    }

    private function decide(Request $request, AdminAccessRequest $accessRequest, string $status): void
    {
        $accessRequest->update([
            'status' => $status,
            'decided_by' => $request->user()->id,
            'decided_at' => now(),
        ]);
    }
}
