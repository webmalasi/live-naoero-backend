<?php

namespace App\Http\Requests\Api\V1\Bookings;

use App\Http\Requests\Api\V1\ApiRequest;

/**
 * A guest's booking, as the address of /return-main names it: SearchType,
 * ReferenceNumber, TravelerSurname. `client` is what the page knows about
 * the browser, for the log only.
 */
class GuestBookingRequest extends ApiRequest
{
    /** How each spelling of SearchType is understood. */
    private const TYPES = [
        'ticketnumber' => 'TicketNumber', 'etticketnumber' => 'TicketNumber', 'eticket' => 'TicketNumber', 'ticket' => 'TicketNumber',
        'pnr' => 'PNR', 'pnrcode' => 'PNR', 'bookingreference' => 'PNR', 'recordlocator' => 'PNR',
    ];

    public function rules(): array
    {
        return [
            'searchType' => ['required', 'string', 'in:TicketNumber,PNR'],
            'referenceNumber' => ['required', 'string', $this->input('searchType') === 'PNR' ? 'regex:/^[A-Z0-9]{5,8}$/' : 'regex:/^\d{13,14}$/'],
            'travelerSurname' => ['required', 'string', 'max:60', "regex:/^[\\pL\\pM][\\pL\\pM '’\\-.]*$/u"],
            'client' => ['nullable', 'array', 'max:30'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'searchType.in' => 'This link is not valid. Please check it, or contact Naoero Airlines.',
            'referenceNumber.required' => 'Enter your ticket number or booking reference.',
            'referenceNumber.regex' => $this->input('searchType') === 'PNR'
                ? 'A booking reference is 5 to 8 letters and numbers, for example 003PV5.'
                : 'A ticket number is 13 digits, for example 1232415191663.',
            'travelerSurname.required' => 'Enter the surname of a passenger on the booking.',
            'travelerSurname.regex' => 'Enter the surname as it appears on the booking.',
        ];
    }

    protected function normalize(array $data): array
    {
        $text = fn (string $key): mixed => is_string($data[$key] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', $data[$key])) : ($data[$key] ?? null);
        $reference = $text('referenceNumber');
        if (is_int($reference)) {
            $reference = (string) $reference;
        }
        if (is_string($reference)) {
            $reference = strtoupper((string) preg_replace('/[\s\-]/', '', $reference));
        }
        $type = $text('searchType');
        if (is_string($type) && $type !== '') {
            $type = self::TYPES[strtolower((string) preg_replace('/[^A-Za-z]/', '', $type))] ?? 'unknown';
        } elseif ($type === null || $type === '') {
            $type = is_string($reference) && preg_match('/^\d{13,14}$/', $reference) ? 'TicketNumber' : 'PNR';
        }

        return ['searchType' => $type, 'referenceNumber' => $reference, 'travelerSurname' => $text('travelerSurname'), 'client' => $data['client'] ?? null];
    }
}
