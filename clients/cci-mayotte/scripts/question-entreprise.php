<?php
// Événement 32 : question 62 « Établissement ou école » renommée « Établissement, école ou entreprise » (demande de Catherine, validée par Jo le 30/11/2026).
use HiEvents\DomainObjects\Enums\QuestionBelongsTo;
use HiEvents\DomainObjects\Enums\QuestionTypeEnum;
use HiEvents\Services\Application\Handlers\Question\DTO\UpsertQuestionDTO;
use HiEvents\Services\Application\Handlers\Question\EditQuestionHandler;
use Illuminate\Support\Facades\DB;

$q = DB::table('questions')->where('id', 62)->where('event_id', 32)->whereNull('deleted_at')->first();
if (!$q || $q->type !== 'SINGLE_LINE_TEXT') {
    throw new RuntimeException('Question inattendue : rien n\'est modifié');
}
auth()->setUser(\HiEvents\Models\User::findOrFail(22));
app(EditQuestionHandler::class)->handle(62, new UpsertQuestionDTO(
    title: 'Établissement, école ou entreprise',
    type: QuestionTypeEnum::SINGLE_LINE_TEXT,
    required: (bool) $q->required,
    options: null,
    event_id: 32,
    product_ids: DB::table('product_questions')->where('question_id', 62)->whereNull('deleted_at')->pluck('product_id')->all(),
    is_hidden: (bool) $q->is_hidden,
    belongs_to: QuestionBelongsTo::ORDER,
    description: $q->description,
));
foreach (DB::table('questions')->where('event_id', 32)->whereNull('deleted_at')->orderBy('order')->orderBy('id')->get() as $r) {
    echo "{$r->id} | {$r->title} | ".($r->required ? 'obligatoire' : 'facultative')."\n";
}
