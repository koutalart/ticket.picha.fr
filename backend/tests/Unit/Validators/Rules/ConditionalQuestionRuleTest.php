<?php

namespace Tests\Unit\Validators\Rules;

use HiEvents\DomainObjects\Enums\QuestionBelongsTo;
use HiEvents\DomainObjects\Enums\QuestionTypeEnum;
use HiEvents\DomainObjects\QuestionDomainObject;
use HiEvents\Validators\Rules\OrderQuestionRule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ConditionalQuestionRuleTest extends TestCase
{
    public function test_required_conditional_question_is_skipped_when_condition_is_not_met(): void
    {
        $validator = $this->validate([
            ['question_id' => 1, 'response' => ['answer' => 'Je cherche un emploi']],
        ]);

        $this->assertFalse($validator->fails(), json_encode($validator->errors()->toArray()));
    }

    public function test_required_conditional_question_must_be_answered_when_condition_is_met(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $this->validate([
            ['question_id' => 1, 'response' => ['answer' => "J'ai un emploi"]],
        ]);
    }

    public function test_conditional_question_is_validated_when_condition_is_met(): void
    {
        $validator = $this->validate([
            ['question_id' => 1, 'response' => ['answer' => "J'ai un emploi"]],
            ['question_id' => 2, 'response' => ['answer' => 'CDI']],
            ['question_id' => 3, 'response' => ['answer' => 'Oui']],
        ]);

        $this->assertFalse($validator->fails(), json_encode($validator->errors()->toArray()));
    }

    public function test_nested_condition_is_hidden_when_its_parent_is_hidden(): void
    {
        $validator = $this->validate([
            ['question_id' => 1, 'response' => ['answer' => 'Je cherche un emploi']],
            ['question_id' => 2, 'response' => ['answer' => '']],
            ['question_id' => 3, 'response' => ['answer' => 'valeur périmée']],
        ]);

        $this->assertFalse($validator->fails(), json_encode($validator->errors()->toArray()));
    }

    public function test_condition_matches_any_checkbox_answer(): void
    {
        $question = (new QuestionDomainObject)->setShowIf(['question_id' => 1, 'values' => ['B', 'C']]);

        $this->assertTrue($question->isShownForAnswer(['A', 'C']));
        $this->assertFalse($question->isShownForAnswer(['A']));
        $this->assertFalse($question->isShownForAnswer(null));
        $this->assertTrue((new QuestionDomainObject)->isShownForAnswer(null));
    }

    public function test_condition_on_a_deleted_question_is_ignored(): void
    {
        $orphan = $this->question(9, QuestionTypeEnum::SINGLE_LINE_TEXT, true, [], ['question_id' => 404, 'values' => ['Oui']]);
        $rule = new OrderQuestionRule(new Collection([$orphan]), new Collection);

        $validator = Validator::make(['order' => ['questions' => []]], ['order.questions' => $rule]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $validator->validate();
    }

    private function validate(array $answers): \Illuminate\Validation\Validator
    {
        $questions = new Collection([
            $this->question(1, QuestionTypeEnum::RADIO, true, ["J'ai un emploi", 'Je cherche un emploi']),
            $this->question(2, QuestionTypeEnum::RADIO, true, ['CDI', 'CDD'], ['question_id' => 1, 'values' => ["J'ai un emploi"]]),
            $this->question(3, QuestionTypeEnum::RADIO, true, ['Oui', 'Non'], ['question_id' => 2, 'values' => ['CDI', 'CDD']]),
        ]);

        $validator = Validator::make(
            ['order' => ['questions' => $answers]],
            ['order.questions' => new OrderQuestionRule($questions, new Collection)],
        );

        $validator->passes();

        return $validator;
    }

    private function question(int $id, QuestionTypeEnum $type, bool $required, array $options, ?array $showIf = null): QuestionDomainObject
    {
        return (new QuestionDomainObject)
            ->setId($id)
            ->setEventId(1)
            ->setTitle('Q'.$id)
            ->setType($type->name)
            ->setBelongsTo(QuestionBelongsTo::ORDER->name)
            ->setRequired($required)
            ->setIsHidden(false)
            ->setOptions($options)
            ->setShowIf($showIf);
    }
}
