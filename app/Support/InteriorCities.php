<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Towns of Côte d'Ivoire outside Abidjan, offered while typing the "Ville de destination" of a shipment to the
 * interior. Any other town may still be typed: the list only helps, and spells the known ones the same way.
 */
class InteriorCities
{
    /** @var list<string> */
    public const ALL = [
        'Abengourou', 'Aboisso', 'Adiaké', 'Adzopé', 'Agboville', 'Agnibilékrou', 'Akoupé', 'Anyama', 'Bangolo',
        'Béoumi', 'Bingerville', 'Biankouma', 'Bondoukou', 'Bongouanou', 'Bonoua', 'Bouaflé', 'Bouaké', 'Bouna',
        'Boundiali', 'Dabou', 'Daloa', 'Danané', 'Daoukro', 'Dimbokro', 'Divo', 'Duékoué', 'Ferkessédougou',
        'Gagnoa', 'Grand-Bassam', 'Grand-Lahou', 'Guiglo', 'Issia', 'Jacqueville', 'Katiola', 'Korhogo',
        'Lakota', 'Man', 'Mankono', 'Odienné', 'Oumé', 'Sassandra', 'San-Pédro', 'Séguéla', 'Sinfra',
        'Soubré', 'Tabou', 'Tanda', 'Tiassalé', 'Tingréla', 'Touba', 'Toumodi', 'Vavoua', 'Yamoussoukro',
        'Zuénoula',
    ];

    /**
     * The town as typed, tidied: a known town in its usual spelling ("bouake", "SAN PEDRO" → "Bouaké",
     * "San-Pédro"), else the words capitalised when typed all in small or capital letters.
     */
    public static function normalize(?string $city): string
    {
        $city = trim((string) preg_replace('/\s+/u', ' ', (string) $city));

        if ($city === '') {
            return '';
        }

        $key = self::key($city);
        $known = collect(self::ALL)->first(fn (string $town) => self::key($town) === $key);

        if ($known !== null) {
            return $known;
        }

        return in_array($city, [mb_strtolower($city), mb_strtoupper($city)], true) ? mb_convert_case(mb_strtolower($city), MB_CASE_TITLE) : $city;
    }

    /** "San-Pédro", "san pedro", "SAN PEDRO" → "sanpedro". */
    private static function key(string $city): string
    {
        return (string) preg_replace('/[^a-z]/', '', Str::lower(Str::ascii($city)));
    }
}
