<?php
// Événement 32, question 63 « Commune » : texte libre remplacé par une liste des 17 communes de Mayotte + « Hors Mayotte » (Jo, 30/11/2026).
use HiEvents\DomainObjects\Enums\QuestionBelongsTo;
use HiEvents\DomainObjects\Enums\QuestionTypeEnum;
use HiEvents\Services\Application\Handlers\Question\DTO\UpsertQuestionDTO;
use HiEvents\Services\Application\Handlers\Question\EditQuestionHandler;
use Illuminate\Support\Facades\DB;

$q = DB::table('questions')->where('id', 63)->where('event_id', 32)->whereNull('deleted_at')->first();
if (!$q || $q->title !== 'Commune') {
    throw new RuntimeException('Question inattendue : rien n\'est modifié');
}
$communes = ['Acoua', 'Bandraboua', 'Bandrélé', 'Bouéni', 'Chiconi', 'Chirongui', 'Dembéni', 'Dzaoudzi', 'Kani-Kéli', 'Koungou',
    'Mamoudzou', 'M\'Tsamboro', 'M\'Tsangamouji', 'Ouangani', 'Pamandzi', 'Sada', 'Tsingoni', 'Hors Mayotte'];
auth()->setUser(\HiEvents\Models\User::findOrFail(22));
app(EditQuestionHandler::class)->handle(63, new UpsertQuestionDTO(
    title: $q->title, type: QuestionTypeEnum::DROPDOWN, required: (bool) $q->required, options: $communes, event_id: 32,
    product_ids: DB::table('product_questions')->where('question_id', 63)->whereNull('deleted_at')->pluck('product_id')->all(),
    is_hidden: (bool) $q->is_hidden, belongs_to: QuestionBelongsTo::ORDER, description: $q->description,
));
$r = DB::table('questions')->where('id', 63)->first();
echo "{$r->type} | ".($r->required ? 'obligatoire' : 'facultative')." | {$r->options}\n";
echo 'Réponses existantes : '.DB::table('question_answers')->where('question_id', 63)->count()."\n";
