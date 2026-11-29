<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\Loyalty;

use HiEvents\DomainObjects\LoyaltyCardDomainObject;
use HiEvents\Http\Actions\BaseAction;
use HiEvents\Repository\Interfaces\LoyaltyCardRepositoryInterface;
use HiEvents\Services\Domain\Loyalty\LoyaltyCardQrRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class GetLoyaltyCardQrPublicAction extends BaseAction
{
    public function __construct(
        private readonly LoyaltyCardRepositoryInterface $cardRepository,
        private readonly LoyaltyCardQrRenderer $renderer,
    ) {}

    public function __invoke(Request $request, string $publicId): Response
    {
        /** @var LoyaltyCardDomainObject|null $card */
        $card = $this->cardRepository->findFirstWhere(['public_id' => $publicId]);

        if ($card === null) {
            return $this->notFoundResponse();
        }

        $response = response($this->renderer->png($card))
            ->header('Content-Type', 'image/png')
            ->header('Cache-Control', 'private, max-age=86400');

        if ($request->boolean('download')) {
            $response->header('Content-Disposition', 'attachment; filename="carte-fidelite.png"');
        }

        return $response;
    }
}
