<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use Doctrine\Common\Collections\Collection;

/** Sloupec boardu (K řešení, Rozpracováno, Hotovo…); pořadí sloupců i tiketů v nich je `position` */
interface Lane
{
	public function getId(): ?int;

	public function getBoard(): Board;

	public function setBoard(Board $board): static;

	public function getName(): string;

	public function setName(string $name): static;

	public function getPosition(): int;

	public function setPosition(int $position): static;

	/** @return Collection<int, Ticket> seřazené podle pozice */
	public function getTickets(): Collection;
}
