<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use Doctrine\Common\Collections\Collection;

/** Kontrolní seznam tiketu - název a odškrtávací položky */
interface Checklist
{
	public function getId(): ?int;

	public function getTicket(): Ticket;

	public function setTicket(Ticket $ticket): static;

	public function getTitle(): string;

	public function setTitle(string $title): static;

	public function getPosition(): int;

	public function setPosition(int $position): static;

	/** @return Collection<int, ChecklistItem> */
	public function getItems(): Collection;

	public function countDone(): int;

	/** Hotovo v procentech (prázdný seznam 0 %) */
	public function getProgress(): int;
}
