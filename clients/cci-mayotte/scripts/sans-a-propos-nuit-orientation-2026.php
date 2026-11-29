<?php
// Événement 32 : texte « À propos » (description) retiré à la demande de Jo le 27/11/2026, pour aller droit à l'inscription. Rejouable.
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use Illuminate\Support\Facades\DB;

$e = DB::table('events')->where('id', 32)->where('account_id', 18)->where('organizer_id', 22)->whereNull('deleted_at')->first();
if (!$e || $e->title !== 'La Nuit de l\'Orientation') {
    throw new RuntimeException('Événement inattendu : rien n\'est modifié');
}
file_put_contents('/tmp/cci-32-description-avant.html', (string) $e->description);
app(EventRepositoryInterface::class)->updateFromArray(32, ['description' => null]);
echo 'Description : '.var_export(DB::table('events')->where('id', 32)->value('description'), true)." (ancienne gardée dans /tmp/cci-32-description-avant.html)\n";
