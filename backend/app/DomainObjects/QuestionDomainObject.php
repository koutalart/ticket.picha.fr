<?php

namespace HiEvents\DomainObjects;

use HiEvents\DomainObjects\Enums\QuestionTypeEnum;
use Illuminate\Support\Collection;

class QuestionDomainObject extends Generated\QuestionDomainObjectAbstract
{
    public ?Collection $products = null;

    public function setProducts(?Collection $products): QuestionDomainObject
    {
        $this->products = $products;
        return $this;
    }

    public function getProducts(): ?Collection
    {
        return $this->products;
    }

    public function isPreDefinedChoice(): bool
    {
        return in_array($this->getType(), [
            QuestionTypeEnum::MULTI_SELECT_DROPDOWN->name,
            QuestionTypeEnum::CHECKBOX->name,
            QuestionTypeEnum::RADIO->name,
            QuestionTypeEnum::DROPDOWN->name,
        ], true);
    }

    public function setOptions(array|string|null $options): self
    {
        if (is_array($options)) {
            $options = array_filter(array_unique($options));
        }

        $this->options = $options;
        return $this;
    }

    public function isFileQuestion(): bool
    {
        return $this->getType() === QuestionTypeEnum::FILE->name;
    }

    public function isAnswerValid(mixed $answer): bool
    {
        if (!isset($answer)) {
            return false;
        }

        if ($this->isFileQuestion()) {
            return empty($answer) || is_int($answer) || (is_string($answer) && ctype_digit($answer));
        }

        if (!$this->isPreDefinedChoice()) {
            return true;
        }

        if (is_string($answer)) {
            return in_array($answer, $this->getOptions(), true);
        }

        return array_diff((array)$answer, $this->getOptions()) === [];
    }

    public function getShowIfQuestionId(): ?int
    {
        $showIf = $this->getShowIf();

        return is_array($showIf) && isset($showIf['question_id']) ? (int)$showIf['question_id'] : null;
    }

    public function getShowIfValues(): array
    {
        $showIf = $this->getShowIf();

        return is_array($showIf) && is_array($showIf['values'] ?? null) ? array_values($showIf['values']) : [];
    }

    public function isShownForAnswer(mixed $parentAnswer): bool
    {
        if ($this->getShowIfQuestionId() === null) {
            return true;
        }

        $given = array_map('strval', array_filter((array)$parentAnswer, fn($value) => $value !== null && $value !== ''));

        return array_intersect($given, $this->getShowIfValues()) !== [];
    }
}
