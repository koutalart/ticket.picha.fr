<?php

namespace HiEvents\Validators\Rules;

use HiEvents\DomainObjects\Enums\AttendeeDetailsCollectionMethod;
use HiEvents\DomainObjects\Enums\ProductType;
use HiEvents\DomainObjects\QuestionDomainObject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ProductQuestionRule extends BaseQuestionRule
{
    private bool $skipBasicAttendeeValidation = false;

    public function __construct(
        Collection $questions,
        Collection $products,
        ?string $attendeeDetailsCollectionMethod = null,
    ) {
        parent::__construct($questions, $products);

        $this->skipBasicAttendeeValidation = $attendeeDetailsCollectionMethod === AttendeeDetailsCollectionMethod::PER_ORDER->name;
    }
    /**
     * @throws ValidationException
     */
    protected function validateRequiredQuestionArePresent(Collection $orderProducts): void
    {
        foreach ($orderProducts as $productData) {
            $productId = $this->getProductIdFromProductPriceId($productData['product_price_id']);
            $questions = $productData['questions'] ?? [];

            $answers = $this->answersByQuestionId($this->orderAnswersFromData(), $questions);
            $requiredQuestionIds = $this->questions
                ->filter(function (QuestionDomainObject $question) use ($productId, $answers) {
                    return $question->getRequired()
                        && !$question->getIsHidden()
                        && $this->isQuestionShown($question, $answers)
                        && $question->getProducts()?->map(fn($product) => $product->getId())->contains($productId);
                })
                ->map(fn(QuestionDomainObject $question) => $question->getId());

            if (array_diff($requiredQuestionIds->toArray(), collect($questions)->pluck('question_id')->toArray())) {
                throw ValidationException::withMessages([
                    __('Required questions have not been answered. You may need to reload the page.')
                ]);
            }
        }
    }

    protected function validateQuestions(mixed $products): array
    {
        $validationMessages = [];
        $usedFileIds = [];

        foreach ($products as $productIndex => $productRequestData) {
            $productDomainObject = $this->getProductDomainObject($productRequestData['product_id']);

            if (!$productDomainObject) {
                $validationMessages['products.' . $productIndex][] = __('This product is outdated. Please reload the page.');
                continue;
            }

            if ($productDomainObject->getProductType() === ProductType::TICKET->name && !$this->skipBasicAttendeeValidation) {
                $validationMessages = [
                    ...$validationMessages,
                    ...$this->validateBasicTicketFields($productRequestData, $productIndex),
                ];
            }

            $questions = $productRequestData['questions'] ?? [];
            $answers = $this->answersByQuestionId($this->orderAnswersFromData(), $questions);
            foreach ($questions as $questionIndex => $question) {
                $questionDomainObject = $this->getQuestionDomainObject($question['question_id'] ?? null);
                $key = 'products.' . $productIndex . '.questions.' . $questionIndex . '.response';
                $response = empty($question['response']) ? null : $question['response'];
                $answer = $response['answer'] ?? $response;

                if (!$questionDomainObject) {
                    $validationMessages[$key . '.answer'][] = __('This question is outdated. Please reload the page.');
                    continue;
                }

                if (!$this->isQuestionShown($questionDomainObject, $answers)) {
                    continue;
                }

                if (is_null($response) && !$questionDomainObject->getRequired()) {
                    continue;
                }

                if ($questionDomainObject->getRequired()) {
                    $validationMessages = $this->validateRequiredFields($questionDomainObject, $response, $key, $validationMessages);
                }

                if (!$questionDomainObject->isAnswerValid($answer)) {
                    $validationMessages[$key . '.answer'][] = __('Please select an option');
                }

                $validationMessages = $this->validateResponseLength($questionDomainObject, $response, $key, $validationMessages);
                $validationMessages = $this->validateFileAnswer($questionDomainObject, $answer, $key, $validationMessages, $usedFileIds);
            }
        }

        return $validationMessages;
    }

    private function validateBasicTicketFields(mixed $productRequestData, int|string $productIndex): array
    {
        $validationMessages = [];

        $validator = Validator::make($productRequestData, [
            'first_name' => ['required', 'string', 'min:1', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email', 'max:100'],
            'email_confirmation' => ['nullable', 'string', 'email', 'max:100', 'same:email'],
        ], [
            'email_confirmation.same' => __('Email addresses do not match'),
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->messages() as $field => $messages) {
                foreach ($messages as $message) {
                    $validationMessages["products.$productIndex.$field"][] = $message;
                }
            }
        }

        return $validationMessages;
    }
}
