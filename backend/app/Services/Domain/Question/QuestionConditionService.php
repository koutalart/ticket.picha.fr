<?php

namespace HiEvents\Services\Domain\Question;

use HiEvents\DomainObjects\Enums\QuestionBelongsTo;
use HiEvents\DomainObjects\Generated\QuestionDomainObjectAbstract;
use HiEvents\DomainObjects\QuestionDomainObject;
use HiEvents\Exceptions\QuestionConditionException;
use HiEvents\Repository\Interfaces\QuestionRepositoryInterface;

class QuestionConditionService
{
    private const MAX_DEPTH = 20;

    public function __construct(
        private readonly QuestionRepositoryInterface $questionRepository,
    ) {}

    /**
     * @throws QuestionConditionException
     */
    public function normalize(?array $showIf, int $eventId, string $belongsTo, ?int $questionId = null): ?array
    {
        if (empty($showIf) || empty($showIf['question_id'])) {
            return null;
        }

        $parentId = (int) $showIf['question_id'];

        if ($questionId !== null && $parentId === $questionId) {
            throw new QuestionConditionException(__('A question cannot depend on itself.'));
        }

        /** @var QuestionDomainObject|null $parent */
        $parent = $this->questionRepository->findFirstWhere([
            QuestionDomainObjectAbstract::ID => $parentId,
            QuestionDomainObjectAbstract::EVENT_ID => $eventId,
        ]);

        if (! $parent) {
            throw new QuestionConditionException(__('The question this one depends on does not exist.'));
        }

        if (! $parent->isPreDefinedChoice()) {
            throw new QuestionConditionException(__('A question can only depend on a question with choices.'));
        }

        if ($belongsTo === QuestionBelongsTo::ORDER->name && $parent->getBelongsTo() !== QuestionBelongsTo::ORDER->name) {
            throw new QuestionConditionException(__('An order question can only depend on another order question.'));
        }

        $values = array_values(array_unique(array_filter(
            array_map('strval', (array) ($showIf['values'] ?? [])),
            fn (string $value) => $value !== '',
        )));

        if ($values === []) {
            throw new QuestionConditionException(__('Choose at least one answer that shows this question.'));
        }

        if (array_diff($values, (array) $parent->getOptions()) !== []) {
            throw new QuestionConditionException(__('The answers chosen for the condition no longer exist. Please choose them again.'));
        }

        if ($questionId !== null) {
            $this->assertNoCycle($parent, $questionId, $eventId);
        }

        return [
            'question_id' => $parentId,
            'values' => $values,
        ];
    }

    /**
     * @throws QuestionConditionException
     */
    private function assertNoCycle(QuestionDomainObject $parent, int $questionId, int $eventId): void
    {
        $current = $parent;

        for ($depth = 0; $depth < self::MAX_DEPTH; $depth++) {
            $nextId = $current->getShowIfQuestionId();

            if ($nextId === null) {
                return;
            }

            if ($nextId === $questionId) {
                throw new QuestionConditionException(__('These conditions would loop back on this question.'));
            }

            $current = $this->questionRepository->findFirstWhere([
                QuestionDomainObjectAbstract::ID => $nextId,
                QuestionDomainObjectAbstract::EVENT_ID => $eventId,
            ]);

            if (! $current) {
                return;
            }
        }

        throw new QuestionConditionException(__('These conditions are nested too deeply.'));
    }
}
