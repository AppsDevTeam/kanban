<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use ADT\Kanbadt\Model\Entities\Enums\ActivityType;

/**
 * Záznam historie tiketu - co se stalo, kdo a kdy. Názvy a jména jsou v `data` jako text
 * z doby změny, historie zůstane čitelná i po přejmenování nebo smazání.
 */
interface Activity
{
	public function getId(): ?int;

	/** @param array<string, string|int|null> $data */
	public static function create(Ticket $ticket, ?Member $actor, ActivityType $type, array $data = []): static;

	public function getTicket(): Ticket;

	/** null = systém nebo smazaný uživatel */
	public function getActor(): ?Member;

	public function getType(): ActivityType;

	public function get(string $key): string|int|null;

	public function getCreatedAt(): \DateTimeImmutable;
}
