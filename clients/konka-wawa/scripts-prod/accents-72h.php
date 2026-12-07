<?php
// Konka Wawa : couleur d'accent de chaque soirée « 72 H à Mayotte » = code couleur du site
// (20 Mamoudzou violet, 21 Ocean Bambo rose, 22 La Marine Acoua orange). Relançable.

use HiEvents\Repository\Interfaces\EventSettingsRepositoryInterface;
use Illuminate\Support\Facades\DB;

const ACCOUNT_ID = 6;
const ORGANIZER_ID = 9;
$accents = [20 => '#7b2ff2', 21 => '#ff2d8f', 22 => '#ff8a1f'];

foreach ($accents as $id => $c) {
    $e = DB::table('events')->where('id', $id)->where('account_id', ACCOUNT_ID)->where('organizer_id', ORGANIZER_ID)->whereNull('deleted_at')->first();
    if (!$e || !str_starts_with($e->title, 'Wawa, 72 H à Mayotte : ')) {
        throw new RuntimeException('Événement '.$id.' inattendu : rien n\'est modifié');
    }
}
DB::transaction(function () use ($accents) {
    foreach ($accents as $id => $c) {
        $t = json_decode((string) DB::table('event_settings')->where('event_id', $id)->value('homepage_theme_settings'), true) ?: [];
        $t['accent'] = $c;
        app(EventSettingsRepositoryInterface::class)->updateWhere(
            attributes: ['homepage_theme_settings' => json_encode($t, JSON_UNESCAPED_UNICODE)],
            where: ['event_id' => $id],
        );
    }
});
foreach ($accents as $id => $c) {
    echo $id.' | '.json_decode((string) DB::table('event_settings')->where('event_id', $id)->value('homepage_theme_settings'), true)['accent']."\n";
}
