<?php

namespace App\Exports;

use App\Models\ProductNotifyRequest;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class ProductNotifyRequestsExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    /**
     * @param  Collection<int, ProductNotifyRequest>  $notifyRequests
     */
    public function __construct(private Collection $notifyRequests) {}

    /**
     * @return Collection<int, ProductNotifyRequest>
     */
    public function collection()
    {
        return $this->notifyRequests;
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return ['Email', 'Locale', 'Signed Up At', 'Notified At'];
    }

    /**
     * @param  ProductNotifyRequest  $notifyRequest
     * @return array<int, mixed>
     */
    public function map($notifyRequest): array
    {
        // A visitor typed the address, and "=" is legal in it: never let it run as a formula.
        $email = preg_match('/^[=+\-@]/', $notifyRequest->email) === 1
            ? "'".$notifyRequest->email
            : $notifyRequest->email;

        return [
            $email,
            $notifyRequest->locale,
            $notifyRequest->consent_at?->toDateTimeString(),
            $notifyRequest->notified_at?->toDateTimeString(),
        ];
    }
}
