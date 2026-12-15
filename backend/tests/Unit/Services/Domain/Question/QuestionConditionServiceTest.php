<?php

namespace Tests\Unit\Services\Domain\Question;

use HiEvents\DomainObjects\Enums\QuestionBelongsTo;
use HiEvents\Exceptions\QuestionConditionException;
use HiEvents\Repository\Interfaces\QuestionRepositoryInterface;
use HiEvents\Services\Domain\Question\QuestionConditionService;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Tests\TestCase;

class QuestionConditionServiceTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private function service(): QuestionConditionService
    {
        return new QuestionConditionService(Mockery::mock(QuestionRepositoryInterface::class));
    }

    public function test_an_empty_condition_normalizes_to_null(): void
    {
        $service = $this->service();

        $this->assertNull($service->normalize(null, 1, QuestionBelongsTo::ORDER->name));
        $this->assertNull($service->normalize([], 1, QuestionBelongsTo::ORDER->name));
        $this->assertNull($service->normalize(['values' => ['a']], 1, QuestionBelongsTo::ORDER->name));
    }

    public function test_a_question_cannot_depend_on_itself(): void
    {
        $this->expectException(QuestionConditionException::class);

        $this->service()->normalize(
            showIf: ['question_id' => 7, 'values' => ['Yes']],
            eventId: 1,
            belongsTo: QuestionBelongsTo::ORDER->name,
            questionId: 7,
        );
    }
}
