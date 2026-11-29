<?php
// Événement 32 : nouvelle couverture 1950x650 (modèle de Jo du 29/11, texte sans point médian ni tiret). L'ancienne est remplacée par le handler.
use HiEvents\DomainObjects\Enums\ImageType;
use HiEvents\Services\Application\Handlers\Images\CreateImageHandler;
use HiEvents\Services\Application\Handlers\Images\DTO\CreateImageDTO;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

$e = DB::table('events')->where('id', 32)->where('account_id', 18)->where('organizer_id', 22)->whereNull('deleted_at')->first();
if (!$e || $e->title !== 'La Nuit de l\'Orientation') {
    throw new RuntimeException('Événement inattendu : rien n\'est modifié');
}
auth()->setUser(\HiEvents\Models\User::findOrFail(22));
$copie = sys_get_temp_dir().'/cci-couverture-v2.jpg';
copy('/tmp/nuit-orientation-2026-couverture-v2.jpg', $copie);
$img = app(CreateImageHandler::class)->handle(new CreateImageDTO(
    userId: 22, accountId: 18,
    image: new UploadedFile($copie, 'nuit-orientation-2026-couverture-v2.jpg', 'image/jpeg', null, true),
    imageType: ImageType::EVENT_COVER, entityId: 32,
));
foreach (DB::table('images')->where('entity_id', 32)->where('entity_type', 'like', '%EventDomainObject')->whereNull('deleted_at')->get() as $i) {
    echo "Image {$i->id} | {$i->type} | {$i->filename}\n";
}
