<?php

namespace Mchervenkov\Inout\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mchervenkov\Inout\Exceptions\InoutException;
use Mchervenkov\Inout\Inout;
use Mchervenkov\Inout\Models\InoutCompanyCourier;
use Mchervenkov\Inout\Models\InoutCourierOffice;
use RuntimeException;

class SyncCourierOffices extends Command
{
    public const API_STATUS_OK = 200;
    public const API_STATUS_NOT_OK = 404;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'inout:sync-courier-offices
                            {courier_id : Inout Courier Id}
                            {--clear= : Clear Database table from records older than X days}
                            {--timeout=5 : Inout API Call timeout}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Gets Inout API Courier Offices and saves it into the database';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {

        if (! Schema::hasTable('inout_company_couriers')) {
            $this->error('Inout Company Couriers table does not exist. Please run inout migration before continue!');

            return 1;
        }

        /** @var InoutCompanyCourier|null $companyCourier */
        $companyCourier = $this->getCompanyCourier();

        if (! $companyCourier) {
            $this->error('Inout Company Courier cannot be found!');

            return 1;
        }

        $this->info('-> Inout Courier Offices');

        try {

            $inout = $this->initInoutClient();

            $this->insertOffices($inout, $companyCourier);

            $this->info(PHP_EOL . 'Status: ' . self::API_STATUS_OK);

        } catch (\Throwable $e) {

            $this->newLine();
            $this->error('Status: ' . self::API_STATUS_NOT_OK);
            $this->error(
                $e->getMessage()
            );

            return 1;
        }

        return 0;
    }

    /**
     * @param Inout $inout
     * @param InoutCompanyCourier $companyCourier
     * @return void
     * @throws InoutException
     */
    protected function insertOffices(Inout $inout, InoutCompanyCourier $companyCourier): void
    {
        $this->info("Sync $companyCourier->name Offices");

        $response = $inout->getCourierOffices($companyCourier->courier_id);

        if (! is_array($response) || $response === []) {
            throw new RuntimeException('Empty or invalid InOut office response.');
        }

        DB::transaction(function () use ($response, $companyCourier): void {
            $bar = $this->output->createProgressBar(count($response));

            foreach ($response as $row) {
                if (! is_array($row) || ! filter_var($row['ID'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                    throw new RuntimeException('Invalid InOut office identifier.');
                }

                if ((int) ($row['COURIER_ID'] ?? 0) !== (int) $companyCourier->courier_id) {
                    throw new RuntimeException('Unexpected InOut courier identifier.');
                }

                $office = InoutCourierOffice::query()->firstOrNew([
                    'courier_id' => $companyCourier->courier_id,
                    'office_id' => $row['ID'],
                ]);
                $office->fill($this->getOfficeData($row));
                if ((int) $office->courier_id === InoutCourierOffice::ACS_COURIER_ID) {
                    $office->city_uuid = $office->acsCityUuid()
                        ?? throw new RuntimeException('Missing ACS city group.');
                }
                $office->is_active = true;
                $office->updated_at = now();
                if (! $office->save()) {
                    throw new RuntimeException('Failed to save InOut office.');
                }

                $bar->advance();
            }

            $this->clear();
            $bar->finish();
        });
    }

    /**
     * clear
     *
     * @return void
     */
    protected function clear(): void
    {
        $days = (int) $this->option('clear');
        if ($days > 0) {
            $clearDate = Carbon::now()->subDays($days)->format('Y-m-d H:i:s');

            $this->info("-> Inout Company Courier Offices: Clearing entries older than: $clearDate");

            $courierId = (int) $this->argument('courier_id');
            $stale = InoutCourierOffice::query()
                ->where('courier_id', $courierId)
                ->where('updated_at', '<=', $clearDate);

            if ($courierId === InoutCourierOffice::ACS_COURIER_ID) {
                $stale->where('is_active', true)->update(['is_active' => false]);
            } else {
                $stale->delete();
            }
        }
    }

    /**
     * @return Inout
     */
    protected function initInoutClient(): Inout
    {
        $inout = new Inout();

        if ($timeout = $this->option('timeout')) {
            $inout->setTimeout((int)$timeout);
        }

        return $inout;
    }

    /**
     * @param array $data
     * @return array
     */
    protected function getOfficeData(array $data): array
    {
        return [
            'office_id' => data_get($data, 'ID'),
            'city_id' => data_get($data, 'CITY_ID'),
            'courier_id' => data_get($data, 'COURIER_ID'),
            'courier_office_id' => data_get($data, 'COURIER_OFFICE_ID'),
            'group_city_id' => data_get($data, 'GROUP_CITY_ID'),
            'geocoded_city_name_local' => data_get($data, 'GEOCODED_CITY_NAME_LOCAL'),
            'geocoded_city_name_latin' => data_get($data, 'GEOCODED_CITY_NAME_LATIN'),
            'geocoded_county_local' => data_get($data, 'GEOCODED_COUNTY_LOCAL'),
            'office_name' => data_get($data, 'OFFICE_NAME'),
            'courier_office_code' => data_get($data, 'COURIER_OFFICE_CODE'),
            'city_name' => data_get($data, 'CITY_NAME'),
            'address' => data_get($data, 'ADDRESS'),
            'latitude' => data_get($data, 'LATITUDE'),
            'longitude' => data_get($data, 'LONGITUDE'),
            'work_end' => data_get($data, 'WORK_END'),
            'work_begin' => data_get($data, 'WORK_BEGIN'),
            'work_begin_saturday' => data_get($data, 'WORK_BEGIN_SATURDAY'),
            'work_end_saturday' => data_get($data, 'WORK_END_SATURDAY'),
            'post_code' => data_get($data, 'POST_CODE'),
            'region' => data_get($data, 'REGION'),
        ];
    }

    /**
     * @return Model|null
     */
    protected function getCompanyCourier(): Model|null
    {
        $courierId = $this->argument('courier_id');

        return InoutCompanyCourier::query()
            ->where('courier_id', $courierId)
            ->first();
    }
}
