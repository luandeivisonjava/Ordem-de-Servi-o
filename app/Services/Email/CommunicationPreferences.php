<?php

namespace App\Services\Email;

use App\Models\CommunicationPreference;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CommunicationPreferences
{
    public function operationalAllowed(User $user): bool
    {
        return CommunicationPreference::where('user_id', $user->id)->value('operational_email') ?? true;
    }

    public function nonessentialAllowed(User $user): bool
    {
        return false; // No nonessential campaigns or delivery channel in this phase.
    }

    public function update(User $actor, User $target, array $preferences): CommunicationPreference
    {
        abort_unless($actor->id === $target->id, 403);
        $data = Validator::make($preferences, ['operational_email' => ['required', 'boolean'], 'nonessential_email' => ['required', 'declined']])->validate();

        return DB::transaction(function () use ($actor, $target, $data) {
            $user = User::with('employee')->lockForUpdate()->findOrFail($actor->id);
            abort_unless($user->canAccessSystem(), 403);

            return CommunicationPreference::updateOrCreate(['user_id' => $target->id], ['operational_email' => (bool) $data['operational_email'], 'nonessential_email' => false]);
        });
    }
}
