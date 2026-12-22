<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use ADT\DoctrineAnonymization\AnonymizationType;
use ADT\DoctrineAnonymization\Attributes\Anonymize;
use ADT\Kanbadt\Model\Entities\Enums\ActivityType;
use Doctrine\ORM\Mapping as ORM;

/**
 * Sloupce a metody záznamu historie tiketu (rozhraní Activity). Entita projektu přidá index
 * na (ticket_id, created_at), feed tiketu se čte podle něj.
 */
trait ActivityTrait
{
	#[ORM\ManyToOne(targetEntity: Ticket::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	protected Ticket $ticket;

	#[ORM\ManyToOne(targetEntity: Member::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	protected ?Member $actor = null;

	#[ORM\Column(type: 'string', length: 30, enumType: ActivityType::class)]
	protected ActivityType $type;

	/** @var array<string, string|int|null> */
	#[ORM\Column(type: 'json')]
	#[Anonymize(AnonymizationType::NOTE)]
	protected array $data = [];

	#[ORM\Column(type: 'datetime_immutable')]
	protected \DateTimeImmutable $createdAt;

	/** @param array<string, string|int|null> $data */
	public static function create(Ticket $ticket, ?Member $actor, ActivityType $type, array $data = []): static
	{
		// Entita projektu nesmí mít konstruktor s povinnými parametry
		$activity = new static(); // @phpstan-ignore new.static
		$activity->ticket = $ticket;
		$activity->actor = $actor;
		$activity->type = $type;
		$activity->data = $data;
		$activity->createdAt = new \DateTimeImmutable();

		return $activity;
	}

	public function getTicket(): Ticket
	{
		return $this->ticket;
	}

	public function getActor(): ?Member
	{
		return $this->actor;
	}

	public function getType(): ActivityType
	{
		return $this->type;
	}

	public function get(string $key): string|int|null
	{
		return $this->data[$key] ?? null;
	}

	public function getCreatedAt(): \DateTimeImmutable
	{
		return $this->createdAt;
	}
}
