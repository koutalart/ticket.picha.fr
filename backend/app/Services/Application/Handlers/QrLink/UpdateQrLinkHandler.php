<?php

declare(strict_types=1);

namespace HiEvents\Services\Application\Handlers\QrLink;

use HiEvents\DomainObjects\Generated\QrLinkDomainObjectAbstract;
use HiEvents\DomainObjects\QrLinkDomainObject;
use HiEvents\Exceptions\QrLinkAliasUnavailableException;
use HiEvents\Exceptions\QrLinkReferenceException;
use HiEvents\Repository\Interfaces\QrLinkRepositoryInterface;
use HiEvents\Services\Application\Handlers\QrLink\DTO\UpsertQrLinkDTO;
use HiEvents\Services\Domain\QrLink\QrLinkShortIdGenerator;

class UpdateQrLinkHandler
{
    public function __construct(
        private readonly QrLinkRepositoryInterface $qrLinkRepository,
        private readonly QrLinkAttributesBuilder $attributesBuilder,
        private readonly QrLinkShortIdGenerator $shortIdGenerator,
    ) {}

    /**
     * @throws QrLinkAliasUnavailableException
     * @throws QrLinkReferenceException
     */
    public function handle(int $qrLinkId, UpsertQrLinkDTO $dto): QrLinkDomainObject
    {
        $attributes = $this->attributesBuilder->build($dto);

        if ($dto->shortId !== null && trim($dto->shortId) !== '') {
            $attributes[QrLinkDomainObjectAbstract::SHORT_ID] = $this->shortIdGenerator->fromAlias($dto->shortId, $qrLinkId);
        }

        return $this->qrLinkRepository->updateByIdWhere(
            id: $qrLinkId,
            attributes: $attributes,
            where: [QrLinkDomainObjectAbstract::ORGANIZER_ID => $dto->organizerId],
        );
    }
}
