<?php

namespace App\Filament\Support;

use App\Support\PhoneNumber;
use Closure;
use Filament\Actions\BulkAction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Exporter la sélection": the selected rows of a back-office list as a spreadsheet (semicolons and a BOM, so that
 * Excel opens it as is), and the Meta advertising audience file built from customers' contacts.
 */
class CsvExport
{
    /**
     * @param  list<string>  $headers
     * @param  Closure(mixed): list<mixed>  $row
     */
    public static function bulkAction(string $name, string $label, string $filename, array $headers, Closure $row): BulkAction
    {
        return BulkAction::make($name)
            ->label($label)
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->action(fn (Collection $records): StreamedResponse => self::download($filename, $headers, $records->map($row)->all(), ';'));
    }

    /**
     * Customer list for a Meta (Facebook / Instagram) custom audience: the column names Meta recognises, phone
     * numbers in international format. Meta hashes the data itself when the file is uploaded.
     *
     * @param  Closure(mixed): array{name: ?string, phone: ?string, email: ?string, city: ?string}  $contact
     */
    public static function metaAudienceAction(string $filename, Closure $contact): BulkAction
    {
        return BulkAction::make('metaAudience')
            ->label('Audience publicitaire Meta (CSV)')
            ->icon('heroicon-o-megaphone')
            ->color('gray')
            ->modalHeading('Audience publicitaire Meta')
            ->modalDescription('Fichier à importer dans le Gestionnaire de publicités Meta (Audiences › Créer une audience › Audience personnalisée › Liste de clients) pour recibler ces personnes sur Facebook et Instagram.')
            ->modalSubmitActionLabel('Télécharger')
            ->action(fn (Collection $records): StreamedResponse => self::download(
                $filename,
                ['phone', 'email', 'fn', 'ln', 'ct', 'country'],
                $records->map(function ($record) use ($contact): array {
                    $data = $contact($record);
                    $first = Str::of((string) $data['name'])->trim()->before(' ')->value();
                    $last = Str::of((string) $data['name'])->trim()->contains(' ') ? Str::of((string) $data['name'])->trim()->after(' ')->value() : '';

                    return [
                        $data['phone'] ? ltrim(PhoneNumber::normalize($data['phone']) ?? $data['phone'], '+') : '',
                        Str::lower((string) $data['email']),
                        Str::lower($first),
                        Str::lower($last),
                        Str::lower((string) $data['city']),
                        'ci',
                    ];
                })->unique()->values()->all(),
                ',',
            ));
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<mixed>>  $rows
     */
    private static function download(string $filename, array $headers, array $rows, string $separator): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows, $separator): void {
            $out = fopen('php://output', 'w');

            if ($separator === ';') {
                fwrite($out, "\u{FEFF}");
            }

            fputcsv($out, $headers, $separator);

            foreach ($rows as $row) {
                fputcsv($out, $row, $separator);
            }

            fclose($out);
        }, $filename.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
