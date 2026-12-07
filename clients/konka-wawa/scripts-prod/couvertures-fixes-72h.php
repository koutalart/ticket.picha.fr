<?php
// Konka Wawa : couverture fine fixe (1920x640, sans vidéo) par soirée « 72 H à Mayotte », aux couleurs du site
// (20 violet, 21 rose, 22 orange). Remplace l'image de couverture et retire les vidéos de couverture. Relançable.

use HiEvents\DomainObjects\Enums\ImageType;
use HiEvents\Services\Application\Handlers\Images\CreateImageHandler;
use HiEvents\Services\Application\Handlers\Images\DeleteImageHandler;
use HiEvents\Services\Application\Handlers\Images\DTO\CreateImageDTO;
use HiEvents\Services\Application\Handlers\Images\DTO\DeleteImageDTO;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

const ACCOUNT_ID = 6;
const ORGANIZER_ID = 9;
const USER_ID = 10;

$ids = [20, 21, 22];
foreach ($ids as $id) {
    $e = DB::table('events')->where('id', $id)->where('account_id', ACCOUNT_ID)->where('organizer_id', ORGANIZER_ID)->whereNull('deleted_at')->first();
    if (!$e || !str_starts_with($e->title, 'Wawa, 72 H à Mayotte : ')) {
        throw new RuntimeException('Événement '.$id.' inattendu : rien n\'est modifié');
    }
    if (!is_readable("/tmp/wawa-couv/wawa-72h-couverture-$id.jpg")) {
        throw new RuntimeException('Image manquante pour '.$id);
    }
}
auth()->setUser(\HiEvents\Models\User::findOrFail(USER_ID));

foreach ($ids as $id) {
    $f = "/tmp/wawa-couv/wawa-72h-couverture-$id.jpg";
    app(CreateImageHandler::class)->handle(new CreateImageDTO(
        userId: USER_ID,
        accountId: ACCOUNT_ID,
        image: new UploadedFile($f, basename($f), 'image/jpeg', null, true),
        imageType: ImageType::EVENT_COVER,
        entityId: $id,
    ));
    $videos = DB::table('images')->where('entity_id', $id)->where('entity_type', 'like', '%EventDomainObject')
        ->whereIn('type', ['EVENT_COVER_VIDEO', 'EVENT_COVER_VIDEO_MOBILE'])->whereNull('deleted_at')->pluck('id');
    foreach ($videos as $imageId) {
        app(DeleteImageHandler::class)->handle(new DeleteImageDTO(imageId: $imageId, userId: USER_ID, accountId: ACCOUNT_ID));
    }
    $types = DB::table('images')->where('entity_id', $id)->where('entity_type', 'like', '%EventDomainObject')
        ->whereIn('type', ['EVENT_COVER', 'EVENT_COVER_VIDEO', 'EVENT_COVER_VIDEO_MOBILE'])->whereNull('deleted_at')->get(['type', 'path']);
    echo $id.' | '.$types->map(fn ($t) => $t->type.' '.basename($t->path))->implode(', ')."\n";
}
