<?php

namespace App\Services\Nutrition;

use App\Models\Nutrition\Child;
use App\Models\Nutrition\ParentalConsent;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;

class ParentalConsentService
{
    public function currentVersion(): string
    {
        return (string) Setting::get('parental_consent_version', '1.0');
    }

    public function currentText(): string
    {
        return (string) Setting::get(
            'parental_consent_text',
            'I confirm that I am the parent or legal guardian of this child and explicitly consent to Nutri Buddy collecting, storing, and processing my child\'s health, growth, nutrition questionnaire, and uploaded lab/blood report data solely for generating and managing personalized diet charts under applicable child data protection standards. I understand I may export or request deletion of this data at any time.'
        );
    }

    public function record(
        User $parent,
        ?int $childId,
        string $scope,
        ?Request $request = null,
        ?string $version = null
    ): ParentalConsent {
        $req = $request ?: request();

        return ParentalConsent::create([
            'user_id' => $parent->id,
            'child_id' => $childId,
            'scope' => $scope,
            'consent_version' => $version ?: $this->currentVersion(),
            'consent_text' => $this->currentText(),
            'consented_at' => now(),
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent() ? mb_substr((string) $req->userAgent(), 0, 500) : null,
        ]);
    }

    public function latestForChild(Child $child): ?ParentalConsent
    {
        return ParentalConsent::query()
            ->where('user_id', $child->user_id)
            ->where('child_id', $child->id)
            ->whereNull('withdrawn_at')
            ->latest('consented_at')
            ->latest('id')
            ->first();
    }
}
