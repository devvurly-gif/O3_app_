<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * Date du jour de l'entreprise (réglage locale.timezone).
 *
 * La base stocke les horodatages en UTC, mais les dates métier (document,
 * règlement, écriture) sont des jours calendaires : à 00 h 30 au Maroc, une
 * vente est du jour, pas de la veille.
 */
class BusinessDate
{
    /** Le jour de l'entreprise, à minuit dans le fuseau de l'application. */
    public static function today(): Carbon
    {
        return self::of(Carbon::now());
    }

    /** Le jour de l'entreprise auquel tombe un instant donné. */
    public static function of(\DateTimeInterface $instant): Carbon
    {
        $timezone = Setting::get('locale', 'timezone') ?: config('app.timezone');

        return Carbon::parse(Carbon::instance($instant)->setTimezone($timezone)->toDateString());
    }
}
