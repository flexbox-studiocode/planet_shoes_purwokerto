<?php

namespace App\Services\Shipping;

final class ShippingAddress
{
    public function __construct(
        public readonly string $province,
        public readonly string $city,
        public readonly string $district,
        public readonly ?string $postalCode = null,
        public readonly ?string $address = null,
        public readonly ?float $latitude = null,
        public readonly ?float $longitude = null,
    ) {}

    public function toArray(): array
    {
        return [
            'province' => $this->province,
            'city' => $this->city,
            'district' => $this->district,
            'postal_code' => $this->postalCode,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
        ];
    }
}
