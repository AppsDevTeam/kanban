<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use Doctrine\Common\Collections\Collection;

/**
 * Tiket - kartička, která se na boardu přetahuje mezi sloupci. Board určuje sloupec, tiket
 * do jiného boardu nepřechází. Detail jako v Trellu: členové, štítky, termín, popis,
 * kontrolní seznamy, přílohy, komentáře a historie.
 */
interface Ticket
{
	public function getId(): ?int;

	public function getLane(): Lane;

	public function setLane(Lane $lane): static;

	public function getBoard(): Board;

	public function getTitle(): string;

	public function setTitle(string $title): static;

	public function getDescription(): ?string;

	public function setDescription(?string $description): static;

	/** @return Collection<int, Member> */
	public function getMembers(): Collection;

	public function hasMember(Member $member): bool;

	public function addMember(Member $member): static;

	public function removeMember(Member $member): static;

	/** @return Collection<int, Label> */
	public function getLabels(): Collection;

	public function hasLabel(Label $label): bool;

	public function addLabel(Label $label): static;

	public function removeLabel(Label $label): static;

	public function getStartDate(): ?\DateTimeImmutable;

	public function setStartDate(?\DateTimeImmutable $startDate): static;

	public function getDueDate(): ?\DateTimeImmutable;

	public function setDueDate(?\DateTimeImmutable $dueDate): static;

	/** Termín je pryč (dnešek ještě ne) a tiket není hotový */
	public function isOverdue(\DateTimeImmutable $today): bool;

	/** Termín je dnes nebo zítra a tiket není hotový */
	public function isDueSoon(\DateTimeImmutable $today): bool;

	public function getCompletedAt(): ?\DateTimeImmutable;

	public function isCompleted(): bool;

	public function setCompleted(bool $completed): static;

	public function getPosition(): int;

	public function setPosition(int $position): static;

	/** @return Collection<int, Checklist> */
	public function getChecklists(): Collection;

	/** @return array{done: int, total: int} položky všech kontrolních seznamů (odznak na kartičce) */
	public function getChecklistProgress(): array;

	/** Kolik z tiketu je hotové (0-1) - hotový celý, rozpracovaný podle kontrolních seznamů */
	public function getCompletion(): float;

	/** @return Collection<int, Attachment> od nejnovější */
	public function getAttachments(): Collection;
}
