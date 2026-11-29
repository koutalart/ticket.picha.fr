<?php
// Organisateur 22 : domaine personnalisé retiré le 29/11 tant que le DNS de lanuitdelorientation.yt n'est pas actif (sinon ticket.picha.fr redirige vers un domaine mort). À rejouer avec domaine-lanuitdelorientation.php une fois le DNS et nginx prêts.
use HiEvents\Services\Application\Handlers\Admin\DTO\UpdateOrganizerCustomDomainDTO;
use HiEvents\Services\Application\Handlers\Admin\UpdateOrganizerCustomDomainHandler;
use Illuminate\Support\Facades\DB;

$o = DB::table('organizers')->where('id', 22)->where('account_id', 18)->whereNull('deleted_at')->first();
if (!$o || $o->name !== 'CCI Mayotte') {
    throw new RuntimeException('Organisateur inattendu : rien n\'est modifié');
}
app(UpdateOrganizerCustomDomainHandler::class)->handle(new UpdateOrganizerCustomDomainDTO(accountId: 18, organizerId: 22, customDomain: null));
echo 'Organisateur 22 | domaine '.DB::table('organizers')->where('id', 22)->value('custom_domain')."\n";
