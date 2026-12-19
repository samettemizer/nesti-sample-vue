<?php

namespace App\Domains\Apartments\Services;

use App\Domains\Apartments\Enums\Currency;
use App\Domains\Apartments\Models\Apartment;
use App\Domains\Apartments\RepositoryContract\ApartmentsRepository;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class ApartmentService
{
    public function __construct(private readonly ApartmentsRepository $repository) {}

    /** Creates an apartment and stores its currency (USD when none is given). */
    public function createApartment(string $actorId, array $input): array
    {
        return DB::transaction(function () use ($actorId, $input): array {
            $created = $this->repository->createApartment($actorId, Arr::except($input, ['currency']));
            if (isset($input['currency'])) {
                Apartment::assignCurrency($created['id'], Currency::from($input['currency']));
            }

            return $this->withCurrency($created);
        });
    }

    /** Updates an apartment; a missing currency keeps the stored one. */
    public function updateApartment(string $actorId, array $input): array
    {
        return DB::transaction(function () use ($actorId, $input): array {
            $updated = $this->repository->updateApartment($actorId, Arr::except($input, ['currency']));
            if (isset($input['currency'])) {
                Apartment::assignCurrency($updated['id'] ?? $input['apartmentId'], Currency::from($input['currency']));
            }

            return $this->withCurrency($updated + ['id' => $input['apartmentId']]);
        });
    }

    /** Lists accessible apartments including their currency. */
    public function listApartments(string $actorId, array $input): array
    {
        $rows = $this->repository->listApartments($actorId, $input);
        $codes = Apartment::currencyCodes(array_values(array_column($rows, 'id')));

        return array_map(
            fn (array $row) => $row + ['currency' => $codes[$row['id']] ?? Currency::UsDollar->value],
            $rows,
        );
    }

    /** Returns apartment details including the currency. */
    public function getApartment(string $actorId, string $apartmentId): array
    {
        return $this->withCurrency($this->repository->getApartment($actorId, ['apartmentId' => $apartmentId]));
    }

    private function withCurrency(array $apartment): array
    {
        $codes = Apartment::currencyCodes([$apartment['id']]);

        return $apartment + ['currency' => $codes[$apartment['id']] ?? Currency::UsDollar->value];
    }
}
