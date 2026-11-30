<?php
// Événement 32, question 61 « Vous êtes » : « Professionnel » devient « Professionnel ou entreprise » (Jo, 30/11/2026). Aucune réponse existante à ce moment.
use HiEvents\DomainObjects\Enums\QuestionBelongsTo;
use HiEvents\DomainObjects\Enums\QuestionTypeEnum;
use HiEvents\Services\Application\Handlers\Question\DTO\UpsertQuestionDTO;
use HiEvents\Services\Application\Handlers\Question\EditQuestionHandler;
use Illuminate\Support\Facades\DB;

$q = DB::table('questions')->where('id', 61)->where('event_id', 32)->whereNull('deleted_at')->first();
$options = json_decode((string) $q?->options, true);
if (!$q || !is_array($options) || !in_array('Professionnel', $options, true)) {
    throw new RuntimeException('Question inattendue : rien n\'est modifié');
}
if (DB::table('question_answers')->where('question_id', 61)->exists()) {
    throw new RuntimeException('Des réponses existent déjà : rien n\'est modifié');
}
$options = array_map(fn ($o) => $o === 'Professionnel' ? 'Professionnel ou entreprise' : $o, $options);
auth()->setUser(\HiEvents\Models\User::findOrFail(22));
app(EditQuestionHandler::class)->handle(61, new UpsertQuestionDTO(
    title: $q->title, type: QuestionTypeEnum::RADIO, required: (bool) $q->required, options: $options, event_id: 32,
    product_ids: DB::table('product_questions')->where('question_id', 61)->whereNull('deleted_at')->pluck('product_id')->all(),
    is_hidden: (bool) $q->is_hidden, belongs_to: QuestionBelongsTo::ORDER, description: $q->description,
));
echo DB::table('questions')->where('id', 61)->value('options')."\n";
