<?php
// Organisateur 22 : lanuitdelorientation.yt ouvre l'événement en cours (site_content.redirect_to_current_event), demande de Jo le 29/11/2026.
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use Illuminate\Support\Facades\DB;

$o = DB::table('organizers')->where('id', 22)->where('account_id', 18)->whereNull('deleted_at')->first();
if (!$o || $o->name !== 'CCI Mayotte') {
    throw new RuntimeException('Organisateur inattendu : rien n\'est modifié');
}
$contenu = json_decode((string) $o->site_content, true) ?: [];
$contenu['redirect_to_current_event'] = true;
app(OrganizerRepositoryInterface::class)->updateFromArray(22, ['site_content' => $contenu]);
echo 'site_content : '.DB::table('organizers')->where('id', 22)->value('site_content')."\n";
