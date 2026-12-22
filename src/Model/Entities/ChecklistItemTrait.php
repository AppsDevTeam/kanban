<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use ADT\DoctrineAnonymization\AnonymizationType;
use ADT\DoctrineAnonymization\Attributes\Anonymize;
use Doctrine\ORM\Mapping as ORM;

/** Sloupce a metody položky kontrolního seznamu (rozhraní ChecklistItem) */
trait ChecklistItemTrait
{
	#[ORM\ManyToOne(targetEntity: Checklist::class, inversedBy: 'items')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	protected Checklist $checklist;

	#[ORM\Column(length: 500)]
	#[Anonymize(AnonymizationType::FREE_TEXT)]
	protected string $text;

	#[ORM\Column(type: 'boolean', options: ['default' => false])]
	protected bool $done = false;

	#[ORM\Column(type: 'integer', options: ['default' => 0])]
	protected int $position = 0;

	#[ORM\ManyToOne(targetEntity: Member::class)]
	#[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
	protected ?Member $assignee = null;

	public function getChecklist(): Checklist
	{
		return $this->checklist;
	}

	public function setChecklist(Checklist $checklist): static
	{
		$this->checklist = $checklist;
		return $this;
	}

	public function getText(): string
	{
		return $this->text;
	}

	public function setText(string $text): static
	{
		$this->text = $text;
		return $this;
	}

	public function isDone(): bool
	{
		return $this->done;
	}

	public function setDone(bool $done): static
	{
		$this->done = $done;
		return $this;
	}

	public function getPosition(): int
	{
		return $this->position;
	}

	public function setPosition(int $position): static
	{
		$this->position = $position;
		return $this;
	}

	public function getAssignee(): ?Member
	{
		return $this->assignee;
	}

	public function setAssignee(?Member $assignee): static
	{
		$this->assignee = $assignee;
		return $this;
	}
}
