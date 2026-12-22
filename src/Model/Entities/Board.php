<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use Doctrine\Common\Collections\Collection;

/**
 * Board - sloupce s tikety, které se mezi sloupci přetahují. Kdo board
 * vidí, rozhoduje projekt; knihovna hlídá jen to, že člen tiketu je členem boardu.
 * Sloupce a metody dává BoardTrait.
 */
interface Board
{
	public function getId(): ?int;

	public function getName(): string;

	public function setName(string $name): static;

	/** @return Collection<int, Member> */
	public function getMembers(): Collection;

	public function addMember(Member $member): static;

	public function removeMember(Member $member): static;

	public function isMember(Member|int $member): bool;

	/** @return Collection<int, Lane> seřazené podle pozice */
	public function getLanes(): Collection;

	public function addLane(Lane $lane): static;

	/** @return Collection<int, Label> */
	public function getLabels(): Collection;

	public function addLabel(Label $label): static;
}
