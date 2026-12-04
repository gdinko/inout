<?php

namespace Mchervenkov\Inout\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Mchervenkov\Inout\Exceptions\InoutException;
use Mchervenkov\Inout\Inout;
use Mchervenkov\Inout\Models\CarrierInoutTracking;

class TrackCarrierInout extends Command
{
    protected $signature = 'inout:track
                            {awb?* : Inout waybill numbers}
                            {--lang= : Language for courier status comments}
                            {--clear= : Delete tracking records older than this many days}
                            {--timeout= : Inout API timeout in seconds}';

    protected $description = 'Track Inout parcels and store their shipment history';

    public function handle(Inout $inout): int
    {
        $clear = $this->option('clear');
        $timeout = $this->option('timeout');

        foreach (['clear' => $clear, 'timeout' => $timeout] as $option => $value) {
            if ($value !== null && filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                $this->error("Option --{$option} must be a positive integer.");

                return self::INVALID;
            }
        }

        if ($timeout !== null) {
            $inout->setTimeout((int) $timeout);
        }

        $companyId = (string) $inout->getCompanyId();
        $testMode = $inout->getTestMode();
        $parcels = array_unique(array_map('trim', $this->parcels()));

        if ($clear !== null) {
            CarrierInoutTracking::query()
                ->where('carrier_account', $companyId)
                ->where('test_mode', $testMode)
                ->where('created_at', '<=', now()->subDays((int) $clear))
                ->delete();
        }

        $failed = false;

        foreach ($parcels as $awb) {
            if ($awb === '') {
                continue;
            }

            try {
                $history = $inout->getShipmentHistory($awb, $this->option('lang'));
            } catch (InoutException | ConnectionException $exception) {
                $this->error("{$awb}: {$exception->getMessage()}");
                $failed = true;

                continue;
            }

            if ($history === []) {
                $this->warn("{$awb}: no tracking events.");

                continue;
            }

            CarrierInoutTracking::query()->updateOrCreate([
                'parcel_id' => $awb,
                'carrier_account' => $companyId,
                'test_mode' => $testMode,
            ], [
                'carrier_signature' => $inout->getSignature(),
                'meta' => ['statusesHistory' => $history],
            ]);

            $latestEvent = end($history);
            $this->info("{$awb}: {$latestEvent['STATUS']}");
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    protected function parcels(): array
    {
        return $this->argument('awb');
    }
}
