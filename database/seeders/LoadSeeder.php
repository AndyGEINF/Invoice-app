<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Customers\Customer;
use App\Domain\Documents\Enums\DocumentStatus;
use App\Domain\Documents\Enums\DocumentType;
use App\Domain\Documents\Enums\InvoiceType;
use App\Domain\Documents\Enums\QuoteStatus;
use App\Domain\Documents\Enums\TaxType;
use App\Domain\Documents\Invoice;
use App\Domain\Documents\Series;
use App\Domain\Issuer\Issuer;
use App\Domain\Shared\DocumentNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Prueba de carga: 9.000 facturas y 1.000 presupuestos de 300 clientes,
 * repartidos en tres años. Inserta por lotes, así que tarda segundos.
 *
 * Solo en una base vacía y nunca en producción, porque ocupa la numeración de
 * las series: `php artisan db:seed --class=LoadSeeder`.
 */
final class LoadSeeder extends Seeder
{
    public const int INVOICES = 9000;

    public const int QUOTES = 1000;

    private const int CUSTOMERS = 300;

    private const int DAYS_BACK = 3 * 365;

    private const int CHUNK = 500;

    private const int VAT_PERCENT = 21;

    /** Una de cada tantas queda en borrador, y una de cada tantas emitidas sin cobrar. */
    private const int DRAFT_EVERY = 50;

    private const int UNPAID_EVERY = 8;

    private const int PAYMENT_DAYS = 30;

    public function run(int $invoices = self::INVOICES, int $quotes = self::QUOTES): void
    {
        if (app()->isProduction() || Invoice::query()->exists()) {
            throw new RuntimeException('LoadSeeder solo se ejecuta en desarrollo y sobre una base sin facturas.');
        }

        $this->call(InstallSeeder::class);
        Issuer::current()->fill(Issuer::factory()->complete()->raw())->save();

        /** @var list<array{id: string, snapshot: string}> $customers */
        $customers = Customer::factory()->count(min(self::CUSTOMERS, $invoices))->create()
            ->map(static fn (Customer $customer): array => [
                'id' => $customer->id,
                'snapshot' => json_encode($customer->toSnapshot(), JSON_THROW_ON_ERROR),
            ])
            ->all();

        DB::transaction(function () use ($customers, $invoices, $quotes): void {
            $this->insertDocuments(DocumentType::Invoice, $invoices, $customers);
            $this->insertDocuments(DocumentType::Quote, $quotes, $customers);

            // Se emiten al final: con la factura emitida ya no se pueden añadir líneas.
            DB::table('documents')
                ->where('type', DocumentType::Invoice->value)
                ->whereNotNull('number')
                ->update(['status' => DocumentStatus::Issued->value]);
        });

        DB::statement('ANALYZE');
    }

    /** @param list<array{id: string, snapshot: string}> $customers */
    private function insertDocuments(DocumentType $type, int $count, array $customers): void
    {
        $series = Series::defaultFor($type) ?? throw new RuntimeException("No hay serie para {$type->value}.");
        $issuer = json_encode(Issuer::current()->toSnapshot(), JSON_THROW_ON_ERROR);
        $today = CarbonImmutable::today();
        $numbers = [];

        foreach (array_chunk(range(0, $count - 1), self::CHUNK) as $chunk) {
            $documents = [];
            $lines = [];
            $taxes = [];

            foreach ($chunk as $i) {
                $isDraft = $i % self::DRAFT_EVERY === 0;
                $date = $today->subDays(self::DAYS_BACK - intdiv($i * self::DAYS_BACK, $count));
                $year = $date->year;
                $number = $isDraft ? null : ($numbers[$year] = ($numbers[$year] ?? 0) + 1);
                $customer = $customers[($i * 7) % count($customers)];
                // Euros enteros: la cuota sale exacta sin redondear.
                $euros = 50 + ($i * 37) % 4000;
                $base = $euros * 100;
                $vat = $euros * self::VAT_PERCENT;
                $id = (string) Str::uuid7($date);

                $documents[] = [
                    'id' => $id,
                    'type' => $type->value,
                    'status' => $type->isFiscal() || $isDraft ? DocumentStatus::Draft->value : QuoteStatus::Sent->value,
                    'series_id' => $isDraft ? null : $series->id,
                    'fiscal_year' => $isDraft ? null : $year,
                    'number' => $number,
                    'full_number' => $number === null ? null : DocumentNumber::of($series->prefix, $number, $series->padding, $year)->full(),
                    'customer_id' => $customer['id'],
                    'issuer_snapshot' => $isDraft ? null : $issuer,
                    'customer_snapshot' => $isDraft ? null : $customer['snapshot'],
                    'issue_date' => $isDraft ? null : $date->toDateString(),
                    'due_date' => $isDraft || ! $type->isFiscal() ? null : $date->addDays(self::PAYMENT_DAYS)->toDateString(),
                    'valid_until' => $type->isFiscal() ? null : $date->addDays(self::PAYMENT_DAYS)->toDateString(),
                    'taxable_base' => $base,
                    'vat_total' => $vat,
                    'total' => $base + $vat,
                    'paid_at' => $isDraft || ! $type->isFiscal() || $i % self::UNPAID_EVERY === 1 ? null : $date->toDateString(),
                    'invoice_type' => $isDraft || ! $type->isFiscal() ? null : InvoiceType::F1->value,
                    'issued_at' => $isDraft || ! $type->isFiscal() ? null : $date,
                    'created_at' => $date,
                    'updated_at' => $date,
                ];
                $lines[] = [
                    'id' => (string) Str::uuid7($date),
                    'document_id' => $id,
                    'position' => 1,
                    'description' => 'Servicio de prueba de carga',
                    'quantity' => 1,
                    'unit_price' => $euros * 1000,
                    'vat_rate' => self::VAT_PERCENT,
                    'line_base' => $base,
                ];
                $taxes[] = [
                    'id' => (string) Str::uuid7($date),
                    'document_id' => $id,
                    'tax_type' => TaxType::Vat->value,
                    'rate' => self::VAT_PERCENT,
                    'base' => $base,
                    'amount' => $vat,
                ];
            }

            DB::table('documents')->insert($documents);
            DB::table('document_lines')->insert($lines);
            DB::table('document_taxes')->insert($taxes);
        }

        $series->update(['next_number' => ($numbers[$today->year] ?? 0) + 1, 'year' => $today->year]);
    }
}
