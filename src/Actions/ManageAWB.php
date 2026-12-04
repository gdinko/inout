<?php

namespace Mchervenkov\Inout\Actions;

use Illuminate\Validation\ValidationException;
use Mchervenkov\Inout\Exceptions\InoutException;
use Mchervenkov\Inout\Exceptions\InoutValidationException;
use Mchervenkov\Inout\Hydrators\PickupAwbCreation;

trait ManageAWB
{
    /**
     * We can now offer you the ability to ask for a AWB details directly from your company’s
     * software or website by taking advantage of "AWB Details Web Service".
     *
     *  GET / AWB_Details_Web_Service_v1.0
     *
     * @param string $awbNumber
     * @return mixed
     * @throws InoutException
     */
    public function awbDetails(string $awbNumber): mixed
    {
        return $this->get("get-awb/$awbNumber", [
            'testMode' => $this->getTestMode(),
        ]);
    }

    /**
     * We can now offer you the ability to ask for a pdf file directly from your company’s
     * software or website by taking advantage of "PDF Web Service".
     *
     * GET / PDF_Web_Service_v1.2
     *
     * @param string $awbNumber
     * @param int $printFileType
     * @return mixed
     * @throws InoutException
     */
    public function awbPrint(string $awbNumber, int $printFileType = 1): mixed
    {
        return $this->get("print/$awbNumber", [
            'testMode' => $this->getTestMode(),
            'printFileType' => $printFileType,
        ]);
    }

    /**
     * We can now offer you the ability to ask for a last shipment status directly from your company’s software or
     * website by taking advantage of "Shipment Status Web Service".
     *
     * GET / Shipment_Status_Web_Service_v1.1
     *
     * @param string $awbNumber
     * @return mixed
     * @throws InoutException
     */
    public function awbStatus(string $awbNumber): mixed
    {
        return $this->get("get-status/$awbNumber", [
            'testMode' => $this->getTestMode(),
        ]);
    }

    /**
     * We can now offer you the ability to ask for a all shipment history directly from your company’s software or
     * website by taking advantage of "Shipment History Web Service".
     *
     * GET / Shipment_History_Web_Service_v1.4
     *
     * @param string $awbNumber
     * @param string|null $lang
     * @return mixed
     * @throws InoutException
     */
    public function awbHistory(string $awbNumber, ?string $lang = null): mixed
    {
        return $this->get('get-status/history/' . rawurlencode($awbNumber), [
            'testMode' => $this->getTestMode(),
            'lang' => $lang,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     * @throws InoutException
     */
    public function getShipmentHistory(string $awbNumber, ?string $lang = null): array
    {
        $response = $this->awbHistory($awbNumber, $lang);
        $history = $response['statusesHistory'] ?? null;

        if (! is_array($history) || array_values($history) !== $history) {
            throw new InoutException('Unexpected Inout shipment history response.');
        }

        foreach ($history as $event) {
            if (! is_array($event) || ! is_string($event['STATUS'] ?? null)) {
                throw new InoutException('Unexpected Inout tracking event.');
            }
        }

        return $history;
    }

    /**
     * @return array<string, mixed>|null
     * @throws InoutException
     */
    public function getLatestTrackingEvent(string $awbNumber, ?string $lang = null): ?array
    {
        $history = $this->getShipmentHistory($awbNumber, $lang);

        return array_pop($history);
    }

    /**
     * We can now offer you the ability to a pick up request for a shipment directly from your company’s software or
     * website by taking advantage of "Shipment Creation".
     *
     * POST / Pickup_AWB_Creation_Web_Service-v1.0
     *
     * @param PickupAwbCreation $pickupAwbCreation
     * @return mixed
     * @throws InoutException
     * @throws ValidationException
     * @throws InoutValidationException
     */
    public function pickupAwbCreation(PickupAwbCreation $pickupAwbCreation): mixed
    {
        return $this->post('awb/pickup', $pickupAwbCreation->validated());
    }
}
