<?php

namespace App\Services\Guests;

use App\Services\Booking\BookingSummary;
use App\Services\Flights\FlightConfigService;
use App\Services\Reference\ReferenceService;
use App\Services\Support\Js;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Zenith's Booking as sections of labelled lines, ready to show: codes read
 * as words, dates in the airport's local time. Nothing in the booking is
 * left out of the answer: what has no line here is in `zenith`.
 */
class GuestBookingView
{
    private const PNR_STATUS = ['Issued' => 'Confirmed (ticketed)', 'Option' => 'On hold, not paid', 'Cancelled' => 'Cancelled', 'Refunded' => 'Refunded', 'WaitingList' => 'Waiting list'];

    private const SEGMENT_STATUS = ['HK' => 'Confirmed', 'KK' => 'Confirmed', 'RR' => 'Reconfirmed', 'TK' => 'Confirmed, schedule changed', 'HL' => 'Waiting list', 'HN' => 'Requested', 'HX' => 'Cancelled', 'XX' => 'Cancelled', 'UN' => 'Not operating', 'UC' => 'Unable to confirm', 'NO' => 'No action taken'];

    private const COUPON_STATUS = ['O' => 'Open', 'C' => 'Checked in', 'L' => 'Boarded', 'F' => 'Flown', 'R' => 'Refunded', 'E' => 'Exchanged', 'V' => 'Void', 'A' => 'Airport control', 'S' => 'Suspended'];

    private const PASSENGER_TYPE = ['AD' => 'Adult', 'ADT' => 'Adult', 'CH' => 'Child', 'CHD' => 'Child', 'CNN' => 'Child', 'IN' => 'Infant', 'INF' => 'Infant', 'INS' => 'Infant with a seat'];

    private const CABIN = ['Y' => 'Economy', 'W' => 'Premium Economy', 'C' => 'Business', 'J' => 'Business', 'F' => 'First'];

    private const CONTACT = ['CTCE' => 'Email', 'CTCM' => 'Mobile', 'CTCH' => 'Home phone', 'CTCB' => 'Work phone', 'CTCT' => 'Agency phone', 'CTCP' => 'Phone'];

    /** @var array<string, string> */
    private array $airports = [];

    /** @var array<string, string> */
    private array $countries = [];

    /** @var array<string, string> */
    private array $documents = [];

    public function __construct(private readonly FlightConfigService $flights, private readonly ReferenceService $reference) {}

    /** @return array{booking: array<string, mixed>, sections: list<array<string, mixed>>, zenith: array<string, mixed>} */
    public function present(array $b): array
    {
        $this->airports = $this->names(fn () => array_column($this->flights->config()['airports'], 'name', 'code'));
        $this->countries = $this->names(fn () => array_column($this->reference->countries(), 'name', 'code'));
        $this->documents = $this->names(fn () => array_column($this->reference->documentTypes(), 'label', 'code'));

        $summary = rescue(fn () => BookingSummary::summarize($b), ['pnr' => $b['PnrInformation']['PnrCode'] ?? null]);
        foreach ($summary['flights'] ?? [] as $i => $f) {
            $summary['flights'][$i] += ['originName' => $this->airport($f['origin']), 'destinationName' => $this->airport($f['destination'])];
        }
        $sections = [];
        foreach (['booking', 'flights', 'passengers', 'tickets', 'services', 'price', 'payments', 'fareRules', 'actions'] as $name) {
            // One odd part of a booking never hides the rest.
            try {
                $section = $this->{$name}($b);
            } catch (Throwable $e) {
                report($e);
                $section = null;
            }
            if ($section !== null && $section['items'] !== []) {
                $sections[] = ['key' => $name, ...$section];
            }
        }
        // A full address, where Zenith gives one relative to its own host.
        if (isset($b['MiscInfo']['TicketPrintHttpLink'])) {
            $b['MiscInfo']['TicketPrintHttpLink'] = BookingSummary::zenithLink($b['MiscInfo']['TicketPrintHttpLink']);
        }
        if (is_array($b['MiscInfo']['BoardingPassList'] ?? null)) {
            foreach ($b['MiscInfo']['BoardingPassList'] as $i => $pass) {
                if (isset($pass['HttpLink'])) {
                    $b['MiscInfo']['BoardingPassList'][$i]['HttpLink'] = BookingSummary::zenithLink($pass['HttpLink']);
                }
            }
        }

        return ['booking' => $summary, 'sections' => $sections, 'zenith' => $b];
    }

    // ------------------------------------------------------------ sections

    private function booking(array $b): array
    {
        $i = $b['PnrInformation'] ?? [];

        return self::section('Your booking', [self::item(null, [
            'Booking reference' => $i['PnrCode'] ?? null,
            'Status' => self::PNR_STATUS[$i['PnrStatusCode'] ?? ''] ?? $i['PnrStatusCode'] ?? null,
            'Booked on (UTC)' => self::date($i['CreatedDateGMT'] ?? null),
            'Last changed (UTC)' => self::date($i['ModifiedDateGMT'] ?? null),
            'Pay by (UTC)' => ($i['PnrStatusCode'] ?? null) === 'Option' ? self::date($i['TimeLimit'] ?? null) : null,
            'Customer number' => $i['RefCustomer'] ?? null,
            'Passengers' => count(Js::list($b['Passengers'] ?? null)) ?: null,
        ])]);
    }

    private function flights(array $b): array
    {
        $items = [];
        foreach (Js::list($b['Segments'] ?? null) as $s) {
            $f = $s['FlightInfo'] ?? [];
            $operator = trim(($f['OperatingAirlineDesignator'] ?? '').($f['OperatingFlightNumber'] ?? ''));
            $number = ($s['AirlineDesignator'] ?? '').($f['FlightNumber'] ?? '');
            $stops = array_map(fn ($x) => $this->airport($x['LocationCode'] ?? $x['AirportCode'] ?? $x['Code'] ?? null), Js::list($f['Stops'] ?? null));
            $minutes = (int) ($f['DurationMinutes'] ?? 0);
            $cabin = $s['BookingClass']['CabinClassCode'] ?? null;
            $items[] = self::item("{$number}: ".$this->airport($s['OriginCode'] ?? null).' to '.$this->airport($s['DestinationCode'] ?? null), [
                'Flight' => $number,
                'Operated by' => $operator !== '' && $operator !== $number ? $operator : null,
                'From' => $this->place($s['OriginCode'] ?? null, $f['OriginAirportTerminal'] ?? null),
                'To' => $this->place($s['DestinationCode'] ?? null, $f['DestinationAirportTerminal'] ?? null),
                'Departs (local time)' => self::date($f['DepartureDate'] ?? null),
                'Arrives (local time)' => self::date($f['ArrivalDate'] ?? null),
                'Duration' => $minutes > 0 ? intdiv($minutes, 60).' h '.($minutes % 60).' min' : null,
                'Stops' => implode(', ', array_filter($stops)) ?: 'Non-stop',
                'Status' => self::SEGMENT_STATUS[$s['BookingClass']['StatusCode'] ?? ''] ?? $s['BookingClass']['StatusCode'] ?? null,
                'Cabin' => self::CABIN[$cabin ?? ''] ?? $cabin,
                'Booking class' => $s['BookingClass']['Code'] ?? null,
                'Aircraft' => $f['EquipmentText'] ?? $f['EquipmentCode'] ?? null,
                'Seats' => $this->seats($b, (string) ($s['Ref'] ?? '')),
                'Remarks' => $f['Remarks'] ?? null,
            ]);
        }

        return self::section('Flights', $items);
    }

    private function passengers(array $b): array
    {
        $items = [];
        $services = Js::list($b['SpecialServices'] ?? null);
        foreach (Js::list($b['Passengers'] ?? null) as $p) {
            $ref = (string) ($p['Ref'] ?? '');
            $rows = [
                'Title' => $p['NameElement']['CivilityCode'] ?? null,
                'First name' => $p['NameElement']['Firstname'] ?? null,
                'Middle name' => $p['NameElement']['Middlename'] ?? null,
                'Surname' => $p['NameElement']['Surname'] ?? null,
                'Type' => self::PASSENGER_TYPE[$p['PassengerTypeCode'] ?? ''] ?? $p['PassengerTypeCode'] ?? null,
            ];
            $more = [];
            foreach ($services as $s) {
                if ((string) ($s['RefPassenger'] ?? '') !== $ref) {
                    continue;
                }
                $code = (string) ($s['Code'] ?? '');
                if (isset(self::CONTACT[$code])) {
                    $more[] = [self::CONTACT[$code], $s['Text'] ?? null];
                }
                if (isset($s['Data']['Adof']['DateOfBirth'])) {
                    $rows['Date of birth'] = self::day($s['Data']['Adof']['DateOfBirth']);
                }
                foreach (Js::list($s['Data']['Docs']['Documents'] ?? null) as $d) {
                    $rows['Date of birth'] ??= self::day($d['DateOfBirth'] ?? null);
                    $type = $this->documents[$d['DocumentTypeCode'] ?? ''] ?? (($d['DocumentTypeCode'] ?? '') === 'PP' ? 'Passport' : 'Travel document');
                    array_push($more,
                        ['Gender', $d['Gender'] ?? null],
                        ["{$type} number", $d['DocumentNumber'] ?? null],
                        ["{$type} issued by", $this->country($d['IssueCountryCode'] ?? null)],
                        ['Nationality', $this->country($d['NationalityCountryCode'] ?? null)],
                        ["{$type} issued on", self::day($d['DocumentIssuanceDate'] ?? null)],
                        ["{$type} expires on", self::day($d['DocumentExpiryDate'] ?? null)],
                        ["Name on {$type}", trim(($d['Firstname'] ?? '').' '.($d['Surname'] ?? ''))]);
                }
            }
            foreach (Js::list($b['TicketInfo']['ETTickets'] ?? null) as $t) {
                if ((string) ($t['RefPassenger'] ?? '') === $ref) {
                    $more[] = ['Ticket number', $t['DocumentNumber'] ?? null];
                }
            }
            foreach (Js::list($b['Segments'] ?? null) as $s) {
                if ($seat = $this->seats($b, (string) ($s['Ref'] ?? ''), $ref)) {
                    $more[] = ['Seat on '.($s['AirlineDesignator'] ?? '').($s['FlightInfo']['FlightNumber'] ?? ''), $seat];
                }
            }
            $items[] = self::item($this->passenger($b, $ref), $rows, $more);
        }

        return self::section('Passengers', $items);
    }

    private function tickets(array $b): array
    {
        $items = [];
        foreach (Js::list($b['TicketInfo']['ETTickets'] ?? null) as $t) {
            $more = [];
            foreach (Js::list($t['Coupons'] ?? null) as $c) {
                $s = $c['SegmentSold'] ?? [];
                $f = $s['FlightInfo'] ?? [];
                $more[] = ['Flight '.($c['CouponOrder'] ?? ''), trim(($s['AirlineDesignator'] ?? '').($f['FlightNumber'] ?? '').' '.$this->airport($s['OriginCode'] ?? null).' to '.$this->airport($s['DestinationCode'] ?? null))
                    .', '.self::date($f['DepartureDate'] ?? null).', '.(self::COUPON_STATUS[$c['StatusCode'] ?? ''] ?? $c['StatusCode'] ?? '')];
            }
            foreach (Js::list($b['FareInfo']['ETTicketFares'] ?? null) as $fare) {
                if ((string) ($fare['Ref'] ?? '') !== (string) ($t['RefETTicketFare'] ?? '-')) {
                    continue;
                }
                foreach (Js::list($fare['OriginDestinationFares'] ?? null) as $od) {
                    foreach (Js::list($od['CouponFares'] ?? null) as $cf) {
                        $more[] = ['Fare basis', $cf['FareBasisCode'] ?? null];
                        foreach (Js::list($cf['BagAllowances'] ?? null) as $bag) {
                            $weight = $bag['Weight'] ?? $bag['TotalWeight'] ?? null;
                            $more[] = [! empty($bag['CarryOn']) ? 'Cabin baggage' : 'Checked baggage', trim((isset($bag['Quantity']) ? (int) $bag['Quantity'].' × ' : '')
                                .($weight !== null ? Js::round2($weight).' '.($bag['WeightMeasureQualifier'] ?? 'KG') : (isset($bag['Quantity']) ? 'piece' : '')))];
                        }
                    }
                }
                $more[] = ['Ticket price', $this->money($b, $fare['SaleCurrencyAmount']['TotalAmount'] ?? null)];
            }
            $items[] = self::item('Ticket '.($t['DocumentNumber'] ?? ''), [
                'Passenger' => $this->passenger($b, (string) ($t['RefPassenger'] ?? '')),
                'Ticket number' => $t['DocumentNumber'] ?? null,
                'Issued on (UTC)' => self::date($t['CreatedGMT'] ?? null),
                'Replaces ticket' => $t['ExchangedDocumentNumber'] ?? null,
                'Original ticket' => ($t['OriginalDocumentNumber'] ?? null) !== ($t['DocumentNumber'] ?? null) ? $t['OriginalDocumentNumber'] ?? null : null,
                'Joined tickets' => implode(', ', array_filter(Js::list($t['ConjunctiveTicketNumbers'] ?? null), 'is_scalar')),
            ], $more);
        }
        foreach (Js::list($b['TicketInfo']['EMDTickets'] ?? null) as $t) {
            $items[] = self::item('Extra '.($t['DocumentNumber'] ?? ''), [
                'Passenger' => $this->passenger($b, (string) ($t['RefPassenger'] ?? '')),
                'Document number' => $t['DocumentNumber'] ?? null,
                'Issued on (UTC)' => self::date($t['CreatedGMT'] ?? null),
            ]);
        }

        return self::section('Tickets and baggage', $items);
    }

    private function services(array $b): array
    {
        $items = [];
        foreach (Js::list($b['SpecialServices'] ?? null) as $s) {
            $code = (string) ($s['Code'] ?? '');
            if ($code === 'SEAT' || $code === 'DOCS' || $code === 'EXT-ADOB' || (isset(self::CONTACT[$code]) && ($s['RefPassenger'] ?? null) !== null)) {
                continue; // with the passenger
            }
            $c = $s['Data']['Pctc'] ?? null;
            $items[] = self::item($code === 'PCTC' ? 'Contact person' : $code, [
                'Passenger' => $this->passenger($b, (string) ($s['RefPassenger'] ?? '')),
                'Flight' => $this->segment($b, (string) ($s['RefSegment'] ?? '')),
                'Details' => is_array($c) ? null : ($s['Text'] ?? null),
                'Name' => $c['ContactFullName'] ?? null, 'Email' => $c['ContactEmail'] ?? null, 'Mobile' => $c['ContactCellPhone'] ?? null,
                'Home phone' => $c['ContactHomePhone'] ?? null, 'Work phone' => $c['ContactWorkPhone'] ?? null, 'Fax' => $c['ContactFaxNumber'] ?? null,
                'Status' => $s['Status'] ?? null,
            ]);
        }
        foreach (Js::list($b['FareInfo']['EMDTicketFares'] ?? null) as $e) {
            $items[] = self::item((string) ($e['Label'] ?? 'Paid extra'), [
                'Passenger' => $this->passenger($b, (string) ($e['RefPassenger'] ?? '')),
                'Price' => $this->money($b, $e['SaleCurrencyAmount']['TotalAmount'] ?? null),
            ]);
        }
        foreach (Js::list($b['MiscInfo']['DCSCoupons'] ?? null) as $d) {
            $items[] = self::item('Check-in', [
                'Passenger' => $this->passenger($b, (string) ($d['RefPassenger'] ?? '')), 'Flight' => $this->segment($b, (string) ($d['RefSegment'] ?? '')),
                'Sequence number' => $d['SequenceNumber'] ?? null, 'Boarding group' => $d['BoardingGroup'] ?? null,
            ]);
        }

        return self::section('Services and contacts', $items);
    }

    private function price(array $b): array
    {
        $total = $b['FareInfo']['SaleCurrencyAmountTotal'] ?? [];
        $taxes = [];
        foreach (Js::list($b['FareInfo']['ETTicketFares'] ?? null) as $fare) {
            foreach (Js::list($fare['Taxes'] ?? null) as $t) {
                $code = trim(($t['Code'] ?? '').(isset($t['CountryCode']) ? " ({$t['CountryCode']})" : ''));
                $taxes[$code] = ($taxes[$code] ?? 0) + (float) ($t['SaleCurrencyAmount'] ?? 0);
            }
        }
        $more = [];
        foreach ($taxes as $code => $amount) {
            $more[] = ["Tax {$code}", $this->money($b, $amount)];
        }
        $miles = (int) ($total['MilesAmount'] ?? 0);

        return self::section('Price', [self::item(null, [
            'Fare' => $this->money($b, $total['BaseAmount'] ?? null),
            'Taxes and charges' => $this->money($b, $total['TaxAmount'] ?? null),
            'Discount' => (float) ($total['DiscountAmount'] ?? 0) != 0.0 ? $this->money($b, $total['DiscountAmount']) : null,
            'Total' => $this->money($b, $total['TotalAmount'] ?? null),
            'Miles' => $miles ?: null,
            'Still to pay' => $this->money($b, $b['FareInfo']['SaleCurrencyTravelerAmountToPay']['TotalAmount'] ?? $b['FareInfo']['SaleCurrencyAmountToPay']['TotalAmount'] ?? null),
        ], $more)]);
    }

    private function payments(array $b): array
    {
        $items = [];
        foreach (Js::list($b['TicketInfo']['Fops'] ?? null) as $f) {
            $card = $f['SecureCardInfo'] ?? $f['UnsecureCardInfo'] ?? [];
            $items[] = self::item(null, [
                'Method' => $f['Code'] ?? null, 'Details' => $f['Text'] ?? null, 'Amount' => $this->money($b, $f['Amount'] ?? null),
                'Card number' => $card['CardNumber'] ?? null, 'Transaction' => $card['TransactionNumber'] ?? null,
                'Record reference' => $f['MiscInfo']['RecordReferenceNumber'] ?? null,
            ]);
        }

        return self::section('Payments', $items);
    }

    private function fareRules(array $b): array
    {
        $items = [];
        $word = fn ($code) => is_string($code) ? ucfirst(strtolower(trim((string) preg_replace('/(?<!^)([A-Z])/', ' $1', $code)))) : null;
        foreach (Js::list($b['FareInfo']['FareRules'] ?? null) as $i => $r) {
            $more = [];
            foreach (['ExchangePenalties' => 'Change fee', 'RefundPenalties' => 'Refund fee'] as $key => $label) {
                foreach (Js::list($r['Details'][$key] ?? null) as $p) {
                    $more[] = [$label.' ('.self::penaltyWindow($p).')', $this->money($b, $p['Amount']['TotalAmount'] ?? null)];
                }
            }
            $items[] = self::item('Fare '.($i + 1), ['Changes' => $word($r['VoluntaryChangeCode'] ?? null), 'Refund' => $word($r['VoluntaryRefundCode'] ?? null),
                'Conditions' => $r['FareConditionText'] ?? null,
                'Minimum stay (days)' => ($r['Details']['MinimumStay'] ?? 0) ?: null, 'Maximum stay (days)' => ($r['Details']['MaximumStay'] ?? 0) ?: null,
                'Book ahead (days)' => ($r['Details']['AdvancePurchaseDays'] ?? 0) ?: null], $more);
        }

        return self::section('Fare rules', $items);
    }

    /** When a penalty applies: hours from departure, negative before it. */
    private static function penaltyWindow(array $p): string
    {
        if (! empty($p['IsNoShowPenalty'])) {
            return 'no-show';
        }
        $from = (int) ($p['FromHours'] ?? -10000);
        $to = (int) ($p['ToHours'] ?? 10000);
        $open = fn (int $hours) => abs($hours) >= 8760; // a year or more: no limit

        return match (true) {
            $open($from) && $open($to) => 'any time',
            $from >= 0 => ($from > 0 ? "from {$from} h " : '').'after departure'.($open($to) ? '' : ", up to {$to} h"),
            $to <= 0 && $open($from) => $to === 0 ? 'before departure' : 'more than '.abs($to).' h before departure',
            $to <= 0 => ($to === 0 ? 'within ' : abs($to).' to ').abs($from).' h before departure',
            default => ($open($from) ? 'any time before' : abs($from).' h before').' to '.($open($to) ? 'any time after' : "{$to} h after").' departure',
        };
    }

    private function actions(array $b): array
    {
        $m = $b['MiscInfo'] ?? [];
        $c = $m['CancelInfo'] ?? [];
        $yes = fn ($v) => $v === null ? null : ($v ? 'Yes' : 'No');
        $links = [];
        if ($url = BookingSummary::zenithLink($m['TicketPrintHttpLink'] ?? null)) {
            $links[] = ['label' => 'Print e-ticket', 'url' => $url];
        }
        foreach (Js::list($m['BoardingPassList'] ?? null) as $i => $pass) {
            if ($url = BookingSummary::zenithLink($pass['HttpLink'] ?? null)) {
                $links[] = ['label' => 'Boarding pass '.($i + 1), 'url' => $url];
            }
        }

        return self::section('Documents and options', [self::item(null, [
            'Can be cancelled' => $yes($c['CanCancel'] ?? null), 'Can be voided' => $yes($c['CanVoid'] ?? null),
            'Can be refunded' => $yes($c['CanRefund'] ?? null), 'Refund can be requested' => $yes($c['CanRequestRefund'] ?? null),
            'Can be exchanged' => isset($m['ExchangeableOriginDestinations']) ? $yes(Js::list($m['ExchangeableOriginDestinations']) !== []) : null,
            'Change waiting for payment' => $yes($m['IsPendingExchange'] ?? null), 'Payment in progress' => $yes($m['HasPendingPayment'] ?? null), 'Refund in progress' => $yes($m['HasPendingRefund'] ?? null),
        ], [], $links)]);
    }

    // ------------------------------------------------------------ pieces

    private static function section(string $title, array $items): array
    {
        return ['title' => $title, 'items' => array_values(array_filter($items))];
    }

    /**
     * @param  array<string, mixed>  $rows
     * @param  list<array{0: string, 1: mixed}>  $more  lines whose label may repeat
     * @param  list<array{label: string, url: string}>  $links
     */
    private static function item(?string $title, array $rows, array $more = [], array $links = []): ?array
    {
        $out = [];
        foreach ([...array_map(null, array_keys($rows), array_values($rows)), ...$more] as [$label, $value]) {
            if (is_scalar($value) && trim((string) $value) !== '') {
                $out[] = ['label' => $label, 'value' => trim((string) $value)];
            }
        }

        return $out === [] && $links === [] ? null : ['title' => $title, 'rows' => $out, 'links' => $links];
    }

    private function seats(array $b, string $segment, ?string $passenger = null): ?string
    {
        $out = [];
        foreach (Js::list($b['SpecialServices'] ?? null) as $s) {
            if (($s['Code'] ?? null) !== 'SEAT' || (string) ($s['RefSegment'] ?? '') !== $segment || ($passenger !== null && (string) ($s['RefPassenger'] ?? '') !== $passenger)) {
                continue;
            }
            $seat = trim(($s['Data']['Seat']['SeatRow'] ?? '').($s['Data']['Seat']['SeatLetter'] ?? '')) ?: trim((string) ($s['Text'] ?? ''));
            if ($seat !== '') {
                $out[] = $passenger !== null ? $seat : trim($this->passenger($b, (string) ($s['RefPassenger'] ?? ''))." {$seat}");
            }
        }

        return $out === [] ? ($passenger === null ? 'Not assigned yet' : null) : implode(', ', $out);
    }

    private function passenger(array $b, string $ref): ?string
    {
        foreach (Js::list($b['Passengers'] ?? null) as $p) {
            if ($ref !== '' && (string) ($p['Ref'] ?? '') === $ref) {
                return trim(($p['NameElement']['Firstname'] ?? '').' '.($p['NameElement']['Surname'] ?? '')) ?: null;
            }
        }

        return null;
    }

    private function segment(array $b, string $ref): ?string
    {
        foreach (Js::list($b['Segments'] ?? null) as $s) {
            if ($ref !== '' && (string) ($s['Ref'] ?? '') === $ref) {
                return ($s['AirlineDesignator'] ?? '').($s['FlightInfo']['FlightNumber'] ?? '').' '.($s['OriginCode'] ?? '').'–'.($s['DestinationCode'] ?? '');
            }
        }

        return null;
    }

    private function airport(mixed $code): ?string
    {
        if (! is_string($code) || $code === '') {
            return null;
        }

        return isset($this->airports[$code]) && $this->airports[$code] !== $code ? "{$this->airports[$code]} ({$code})" : $code;
    }

    private function place(mixed $code, mixed $terminal): ?string
    {
        return $this->airport($code).(is_scalar($terminal) && (string) $terminal !== '' ? ", terminal {$terminal}" : '');
    }

    private function country(mixed $code): ?string
    {
        return is_string($code) ? ($this->countries[$code] ?? $code) : null;
    }

    private function money(array $b, mixed $amount): ?string
    {
        return is_numeric($amount) ? trim(BookingSummary::currency($b).' '.number_format((float) $amount, 2)) : null;
    }

    private static function date(mixed $value): ?string
    {
        return self::format($value, 'D j M Y, H:i');
    }

    private static function day(mixed $value): ?string
    {
        return self::format($value, 'j M Y');
    }

    private static function format(mixed $value, string $format): ?string
    {
        if (! is_string($value) || $value === '' || str_starts_with($value, '0001-')) {
            return null;
        }

        return rescue(fn () => CarbonImmutable::parse($value)->format($format), $value, false);
    }

    /**
     * Names for codes; the codes themselves when Zenith can't give them now
     * (tried again after a minute, so a guest isn't kept waiting each time).
     *
     * @return array<string, string>
     */
    private function names(callable $load): array
    {
        if (RateLimiter::tooManyAttempts('guest-names-failed', 3)) {
            return [];
        }
        try {
            return $load();
        } catch (Throwable $e) {
            RateLimiter::hit('guest-names-failed', 60);

            return [];
        }
    }
}
