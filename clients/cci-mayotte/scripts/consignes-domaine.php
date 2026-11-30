<?php
// Consignes SMS de l'organisateur 22 : adresse d'inscription lanuitdelorientation.yt (30/11/2026).
use HiEvents\Services\Application\Handlers\Sms\DTO\UpdateOrganizerSmsSettingsDTO;
use HiEvents\Services\Application\Handlers\Sms\UpdateOrganizerSmsSettingsHandler;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelData\Optional;

$avant = (string) DB::table('organizer_sms_settings')->where('organizer_id', 22)->value('assistant_instructions');
$apres = str_replace('sur ticket.picha.fr/event/32', 'sur lanuitdelorientation.yt', $avant);
if ($apres === $avant) {
    throw new RuntimeException('Passage introuvable : rien n\'est modifié');
}
app(UpdateOrganizerSmsSettingsHandler::class)->handle(new UpdateOrganizerSmsSettingsDTO(
    accountId: 18, organizerId: 22, apiKey: new Optional, fromNumber: new Optional,
    assistantEnabled: new Optional, assistantInstructions: $apres,
));
echo 'ok : '.(str_contains((string) DB::table('organizer_sms_settings')->where('organizer_id', 22)->value('assistant_instructions'), 'lanuitdelorientation.yt') ? 'oui' : 'non')."\n";
