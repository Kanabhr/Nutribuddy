<?php

namespace Database\Seeders;

use App\Models\ExpertEndorsement;
use App\Models\Setting;
use App\Support\ExpertEndorsementConfig;
use Illuminate\Database\Seeder;

class ExpertEndorsementSeeder extends Seeder
{
    public function run(): void
    {
        $endorsements = [
            [
                'name' => 'Dr. Anita Nair',
                'credentials' => 'MBBS, DCH · Pediatrician, Bangalore · 18 yrs experience',
                'quote' => 'As a pediatrician, I am selective about what I recommend. Transparent formulas and third-party testing give me confidence to recommend it to my patients.',
                'video_label' => 'Dr. Anita Nair — Pediatrician, Bangalore',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'name' => 'Dr. Rajesh Kapoor',
                'credentials' => 'MD Pediatrics · AIIMS Alumni · Delhi',
                'quote' => 'Clinically appropriate dosages paired with bioavailable nutrients make this a science-backed daily option.',
                'video_label' => null,
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'name' => 'Dt. Meena Iyer',
                'credentials' => 'Certified Pediatric Nutritionist · Chennai',
                'quote' => 'Natural fruit extracts, zero artificial additives, and balanced formulations align well with everyday family nutrition.',
                'video_label' => null,
                'sort_order' => 3,
                'is_active' => true,
            ],
        ];

        foreach ($endorsements as $row) {
            ExpertEndorsement::firstOrCreate(
                ['name' => $row['name'], 'product_id' => null],
                $row
            );
        }

        if (Setting::where('key', ExpertEndorsementConfig::SETTING_STATS)->doesntExist()) {
            Setting::set(
                ExpertEndorsementConfig::SETTING_STATS,
                json_encode(ExpertEndorsementConfig::defaultStats()),
                ExpertEndorsementConfig::SETTING_GROUP
            );
        }
    }
}
