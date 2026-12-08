<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\Sms;

use HiEvents\Exceptions\InvalidSmsPhoneNumberException;
use HiEvents\Exceptions\ResourceNotFoundException;
use HiEvents\Http\Actions\BaseAction;
use HiEvents\Http\Request\Sms\SubscribeToSmsListRequest;
use HiEvents\Http\ResponseCodes;
use HiEvents\Services\Application\Handlers\Sms\DTO\SubscribeToSmsListDTO;
use HiEvents\Services\Application\Handlers\Sms\SubscribeToSmsListHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class SubscribeToSmsListPublicAction extends BaseAction
{
    public function __construct(
        private readonly SubscribeToSmsListHandler $handler,
    ) {}

    public function __invoke(SubscribeToSmsListRequest $request, int $organizerId): JsonResponse
    {
        try {
            $this->handler->handle(new SubscribeToSmsListDTO(
                organizer_id: $organizerId,
                first_name: (string) $request->input('first_name', ''),
                phone: (string) $request->input('phone', ''),
                source: $request->filled('source') ? (string) $request->input('source') : null,
                website: $request->filled('website') ? (string) $request->input('website') : null,
            ));
        } catch (ResourceNotFoundException $exception) {
            return $this->errorResponse($exception->getMessage(), ResponseCodes::HTTP_NOT_FOUND);
        } catch (InvalidSmsPhoneNumberException $exception) {
            throw ValidationException::withMessages(['phone' => $exception->getMessage()]);
        }

        return $this->jsonResponse(['message' => __('You are subscribed.')], ResponseCodes::HTTP_CREATED);
    }
}
