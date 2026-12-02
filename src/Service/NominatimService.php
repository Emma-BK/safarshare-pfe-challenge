<?php

namespace App\Service;

use App\Entity\City;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class NominatimService
{
    private const BASE_URL = 'https://nominatim.openstreetmap.org/search';
    private const USER_AGENT = 'SafarShare-Covoiturage-PFE/1.0 (education-media-challenge)';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    /**
     * Géocode une ville marocaine via l'API publique Nominatim (OpenStreetMap)
     * en respectant la politique d'utilisation (User-Agent explicite + timeout court).
     *
     * @return array{latitude: float, longitude: float, display_name: string, source: string}|null
     */
    public function geocodeCity(string $cityName, string $countryCode = 'ma'): ?array
    {
        $query = trim($cityName);
        if ($query === '') {
            return null;
        }

        try {
            $response = $this->httpClient->request('GET', self::BASE_URL, [
                'query' => [
                    'q' => $query,
                    'countrycodes' => $countryCode,
                    'format' => 'json',
                    'limit' => 1,
                    'addressdetails' => 1,
                ],
                'headers' => [
                    'User-Agent' => self::USER_AGENT,
                    'Accept' => 'application/json',
                    'Accept-Language' => 'fr',
                ],
                'timeout' => 5.0,
            ]);

            if ($response->getStatusCode() !== 200) {
                return null;
            }

            $data = $response->toArray(false);
            if (!is_array($data) || $data === []) {
                return null;
            }

            $first = $data[0];

            return [
                'latitude' => (float) $first['lat'],
                'longitude' => (float) $first['lon'],
                'display_name' => (string) ($first['display_name'] ?? $query),
                'source' => 'nominatim',
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    public function enrichCityCoordinates(City $city): bool
    {
        $result = $this->geocodeCity($city->getName());
        if ($result === null) {
            return false;
        }

        $city->setLatitude($result['latitude']);
        $city->setLongitude($result['longitude']);
        $city->setNominatimDisplayName($result['display_name']);

        return true;
    }
}
