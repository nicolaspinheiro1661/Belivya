<?php

namespace App\Http\Controllers;

use App\Data\CurrentTenant;
use App\Enums\DataRequestStatus;
use App\Models\DataRequest;
use App\Models\Scopes\TenantScope;
use Illuminate\View\View;

/**
 * Confirms a data subject request from the emailed link. The raw token is
 * the credential (stored only as a SHA-256 hash, like manage links); it
 * expires with the unverified-request retention window.
 */
class DataRequestVerificationController extends Controller
{
    public function __invoke(string $token): View
    {
        $request = DataRequest::query()
            ->withoutGlobalScope(TenantScope::class)
            ->with('team')
            ->where('verification_token_hash', hash('sha256', $token))
            ->first();

        abort_if($request === null, 404);

        app(CurrentTenant::class)->set($request->team);

        $expired = $request->created_at?->lt(now()->subDays((int) config('belivya.privacy.unverified_request_days', 7))) ?? true;

        if ($request->status === DataRequestStatus::Unverified && ! $expired) {
            $request->forceFill([
                'status' => DataRequestStatus::Open,
                'verified_at' => now(),
            ])->save();
        }

        return view('privacy.verified', [
            'dataRequest' => $request,
            'expired' => $request->status === DataRequestStatus::Unverified && $expired,
        ]);
    }
}
