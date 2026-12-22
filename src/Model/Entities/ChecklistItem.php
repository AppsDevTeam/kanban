<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

/** Položka kontrolního seznamu; přiřazený (@ v položce) je člen boardu */
interface ChecklistItem
{
	public function getId(): ?int;

	public function getChecklist(): Checklist;

	public function setChecklist(Checklist $checklist): static;

	public function getText(): string;

	public function setText(string $text): static;

	public function isDone(): bool;

	public function setDone(bool $done): static;

	public function getPosition(): int;

	public function setPosition(int $position): static;

	public function getAssignee(): ?Member;

	public function setAssignee(?Member $assignee): static;
}
