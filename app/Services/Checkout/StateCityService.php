<?php

namespace App\Services\Checkout;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

class StateCityService
{
    private const STATE_CITY_JSON = 'app/india_states_districts.json';

    /**
     * Memoized data per request to avoid multiple cache reads
     */
    private ?array $memoizedData = null;

    public function getStateCityData(): array
    {
        if ($this->memoizedData !== null) {
            return $this->memoizedData;
        }

        $path = storage_path(self::STATE_CITY_JSON);
        $mtime = File::exists($path) ? (string) File::lastModified($path) : '0';
        if (Cache::get('india_states_cities_data_v2_mtime') !== $mtime) {
            Cache::forget('india_states_cities_data_v2');
            Cache::forever('india_states_cities_data_v2_mtime', $mtime);
        }

        $this->memoizedData = Cache::rememberForever('india_states_cities_data_v2', function () use ($path) {

            if (! File::exists($path)) {
                return [];
            }

            $data = json_decode(File::get($path), true);

            if (! is_array($data)) {
                return [];
            }

            $states = [];
            foreach ($data as $code => $state) {
                if (! is_array($state)) {
                    continue;
                }

                // Use the code as-is from the JSON, just trim and validate it
                $stateCode = trim((string) $code);

                if ($stateCode === '') {
                    continue;
                }

                // Support both 'cities' and 'districts' keys
                $items = $state['districts'] ?? $state['cities'] ?? [];

                $states[$stateCode] = [
                    'name' => (string) ($state['name'] ?? ''),
                    'cities' => is_array($items) ? $items : [],
                ];
            }

            return $states;
        });

        return $this->memoizedData;
    }

    public function checkoutStates(): array
    {
        return collect($this->getStateCityData())
            ->map(fn (array $state, string $code) => [
                'code' => $code,
                'name' => $state['name'] ?: $code,
            ])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    public function resolveStateInfo(?string $stateInput): ?array
    {
        $needle = trim((string) $stateInput);
        if ($needle === '') {
            return null;
        }

        $data = $this->getStateCityData();

        if (isset($data[$needle])) {
            return array_merge(['code' => $needle], $data[$needle]);
        }

        foreach ($data as $code => $state) {
            if (strcasecmp((string) $code, $needle) === 0 || strcasecmp((string) ($state['name'] ?? ''), $needle) === 0) {
                return array_merge(['code' => (string) $code], $state);
            }
        }

        return null;
    }

    public function checkoutCitiesForState(string $stateCode): ?array
    {
        $state = $this->resolveStateInfo($stateCode);

        if (! $state) {
            return null;
        }

        return collect($state['cities'] ?? [])
            ->filter(fn ($city) => is_string($city) && trim($city) !== '')
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    /**
     * Resolves a submitted city / district strictly against the verified catalog for a given state.
     * Returns canonical catalog casing on match or null when unrecognized.
     */
    public function resolveCanonicalCity(?string $stateInput, ?string $cityInput): ?string
    {
        $stateInfo = $this->resolveStateInfo($stateInput);
        $needle = trim((string) $cityInput);
        if (! $stateInfo || $needle === '') {
            return null;
        }

        $cities = $this->checkoutCitiesForState($stateInfo['code']) ?? [];
        $matched = collect($cities)->first(fn (string $city) => strcasecmp($city, $needle) === 0);

        return is_string($matched) ? $matched : null;
    }
}
