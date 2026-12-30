<?php

namespace App\Domains\Money\Application;

use App\Domains\Money\ExchangeRates\ExchangeRateDriverFactory;
use App\Domains\Money\Models\ExchangeRateProvider;
use Illuminate\Database\Eloquent\Collection;

class ExchangeRateProviderService
{
    /** @param array<string, mixed> $payload */
    public function create(array $payload): ExchangeRateProvider
    {
        return ExchangeRateProvider::create($payload);
    }

    /** @param array<string, mixed> $payload */
    public function update(ExchangeRateProvider $provider, array $payload): ExchangeRateProvider
    {
        $provider->update($payload);

        return $provider;
    }

    /**
     * The active providers of one company that already cover any of these
     * currencies. Each company looks its rates up through its own providers,
     * so what another company covers is no obstacle.
     *
     * @param  array<int, string>  $currencies
     * @return Collection<int, ExchangeRateProvider>
     */
    public function checkActiveCurrencies(int $companyId, array $currencies, ?ExchangeRateProvider $except = null): Collection
    {
        if (empty($currencies)) {
            return new Collection;
        }

        return ExchangeRateProvider::query()
            ->where('company_id', $companyId)
            ->where('active', true)
            ->when($except, fn ($query) => $query->whereKeyNot($except->getKey()))
            ->where(function ($query) use ($currencies): void {
                foreach ($currencies as $currency) {
                    $query->orWhereJsonContains('currencies', $currency);
                }
            })
            ->get();
    }

    /** @param array<string, mixed> $configuration */
    public function validateProvider(array $configuration): array
    {
        return ExchangeRateDriverFactory::make(
            $configuration['driver'],
            $configuration['key'],
            $configuration['driver_config'] ?? [],
        )->validateConnection();
    }

    public function getExchangeRate(
        string $driver,
        string $apiKey,
        array $driverConfig,
        string $baseCurrency,
        string $targetCurrency,
    ): array {
        return ExchangeRateDriverFactory::make($driver, $apiKey, $driverConfig)
            ->getExchangeRate($baseCurrency, $targetCurrency);
    }

    /** @return array<int, string> */
    public function getSupportedCurrencies(string $driver, string $apiKey, array $driverConfig = []): array
    {
        return ExchangeRateDriverFactory::make($driver, $apiKey, $driverConfig)
            ->getSupportedCurrencies();
    }
}
