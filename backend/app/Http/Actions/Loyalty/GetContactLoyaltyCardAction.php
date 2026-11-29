<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\Loyalty;

use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\Http\Actions\BaseAction;
use HiEvents\Repository\Interfaces\LoyaltyCardRepositoryInterface;
use HiEvents\Repository\Interfaces\LoyaltyProgramRepositoryInterface;
use HiEvents\Resources\Loyalty\LoyaltyCardResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GetContactLoyaltyCardAction extends BaseAction
{
    public function __construct(
        private readonly LoyaltyCardRepositoryInterface $cardRepository,
        private readonly LoyaltyProgramRepositoryInterface $programRepository,
    ) {}

    public function __invoke(Request $request, int $organizerId, int $contactId): JsonResponse
    {
        $this->isActionAuthorized($organizerId, OrganizerDomainObject::class);

        $card = $this->cardRepository->findFirstWhere([
            'organizer_id' => $organizerId,
            'contact_id' => $contactId,
        ]);
        $program = $card === null ? null : $this->programRepository->findFirstWhere(['id' => $card->getLoyaltyProgramId()]);

        return $this->jsonResponse($card === null || $program === null ? null : array_merge(
            (new LoyaltyCardResource($card))->toArray($request),
            [
                'stamps_required' => $program->getStampsRequired(),
                'reward_description' => $program->getRewardDescription(),
                'in_apple_wallet' => $card->getAppleMobilePassId() !== null,
                'in_google_wallet' => $card->getGoogleMobilePassId() !== null,
                'created_at' => $card->getCreatedAt(),
            ],
        ), wrapInData: true);
    }
}
