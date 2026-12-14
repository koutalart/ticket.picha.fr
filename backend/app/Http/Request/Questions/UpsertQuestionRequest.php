<?php

namespace HiEvents\Http\Request\Questions;

use HiEvents\DomainObjects\Enums\QuestionBelongsTo;
use HiEvents\DomainObjects\Enums\QuestionTypeEnum;
use HiEvents\Http\Request\BaseRequest;
use Illuminate\Validation\Rule;

class UpsertQuestionRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'title' => ['string', 'required'],
            'description' => ['string', 'nullable', 'max:10000'],
            'type' => ['required', Rule::in(QuestionTypeEnum::valuesArray())],
            'product_ids' => ['array', 'required_if:belongs_to,PRODUCT'],
            'belongs_to' => [
                ['required', Rule::in([QuestionBelongsTo::PRODUCT->name, QuestionBelongsTo::ORDER->name])],
            ],
            'options' => 'max:2000|required_if:type,CHECKBOX,RADIO',
            'required' => 'required|boolean',
            'is_hidden' => 'required|boolean',
            'show_if' => ['nullable', 'array'],
            'show_if.question_id' => ['required_with:show_if', 'integer'],
            'show_if.values' => ['required_with:show_if', 'array', 'min:1', 'max:50'],
            'show_if.values.*' => ['string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'product_ids.required_if' => __('Please select at least one product.'),
        ];
    }
}
