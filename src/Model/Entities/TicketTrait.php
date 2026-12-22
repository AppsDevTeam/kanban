<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use ADT\DoctrineAnonymization\AnonymizationType;
use ADT\DoctrineAnonymization\Attributes\Anonymize;
use ADT\Kanbadt\Model\Progress;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Sloupce a metody tiketu (rozhraní Ticket) */
trait TicketTrait
{
	#[ORM\ManyToOne(targetEntity: Lane::class, inversedBy: 'tickets')]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	protected Lane $lane;

	#[ORM\Column(length: 255, nullable: false)]
	#[Anonymize(AnonymizationType::FREE_TEXT)]
	protected string $title;

	#[ORM\Column(type: 'text', nullable: true)]
	#[Anonymize(AnonymizationType::NOTE)]
	protected ?string $description = null;

	/** @var Collection<int, Member> členové tiketu - jen členové boardu */
	#[ORM\ManyToMany(targetEntity: Member::class)]
	#[ORM\JoinTable(name: 'kanbadt_ticket_member')]
	#[ORM\JoinColumn(onDelete: 'CASCADE')]
	#[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
	protected Collection $members;

	/** @var Collection<int, Label> */
	#[ORM\ManyToMany(targetEntity: Label::class)]
	#[ORM\JoinTable(name: 'kanbadt_ticket_label')]
	#[ORM\JoinColumn(onDelete: 'CASCADE')]
	#[ORM\InverseJoinColumn(name: 'label_id', onDelete: 'CASCADE')]
	#[ORM\OrderBy(['id' => 'ASC'])]
	protected Collection $labels;

	#[ORM\Column(type: 'date_immutable', nullable: true)]
	protected ?\DateTimeImmutable $startDate = null;

	#[ORM\Column(type: 'date_immutable', nullable: true)]
	protected ?\DateTimeImmutable $dueDate = null;

	/** Kdy byl tiket označený jako hotový; null = nehotový */
	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	protected ?\DateTimeImmutable $completedAt = null;

	#[ORM\Column(type: 'integer', options: ['default' => 0])]
	protected int $position = 0;

	/** @var Collection<int, Checklist> */
	#[ORM\OneToMany(targetEntity: Checklist::class, mappedBy: 'ticket')]
	#[ORM\OrderBy(['position' => 'ASC', 'id' => 'ASC'])]
	protected Collection $checklists;

	/** @var Collection<int, Attachment> soubory v úložišti maže TicketService, ne ORM */
	#[ORM\OneToMany(targetEntity: Attachment::class, mappedBy: 'ticket')]
	#[ORM\OrderBy(['createdAt' => 'DESC', 'id' => 'DESC'])]
	protected Collection $attachments;

	public function __construct()
	{
		$this->initTicket();
	}

	protected function initTicket(): void
	{
		$this->members = new ArrayCollection();
		$this->labels = new ArrayCollection();
		$this->checklists = new ArrayCollection();
		$this->attachments = new ArrayCollection();
	}

	public function getLane(): Lane
	{
		return $this->lane;
	}

	public function setLane(Lane $lane): static
	{
		$this->lane = $lane;
		return $this;
	}

	public function getBoard(): Board
	{
		return $this->lane->getBoard();
	}

	public function getTitle(): string
	{
		return $this->title;
	}

	public function setTitle(string $title): static
	{
		$this->title = $title;
		return $this;
	}

	public function getDescription(): ?string
	{
		return $this->description;
	}

	public function setDescription(?string $description): static
	{
		$this->description = $description;
		return $this;
	}

	/** @return Collection<int, Member> */
	public function getMembers(): Collection
	{
		return $this->members;
	}

	public function hasMember(Member $member): bool
	{
		return $this->members->exists(fn (int|string $key, Member $item): bool => $item->getId() === $member->getId());
	}

	public function addMember(Member $member): static
	{
		if (!$this->hasMember($member)) {
			$this->members->add($member);
		}
		return $this;
	}

	public function removeMember(Member $member): static
	{
		foreach ($this->members as $key => $item) {
			if ($item->getId() === $member->getId()) {
				$this->members->remove($key);
			}
		}
		return $this;
	}

	/** @return Collection<int, Label> */
	public function getLabels(): Collection
	{
		return $this->labels;
	}

	public function hasLabel(Label $label): bool
	{
		return $this->labels->contains($label);
	}

	public function addLabel(Label $label): static
	{
		if (!$this->labels->contains($label)) {
			$this->labels->add($label);
		}
		return $this;
	}

	public function removeLabel(Label $label): static
	{
		$this->labels->removeElement($label);
		return $this;
	}

	public function getStartDate(): ?\DateTimeImmutable
	{
		return $this->startDate;
	}

	public function setStartDate(?\DateTimeImmutable $startDate): static
	{
		$this->startDate = $startDate;
		return $this;
	}

	public function getDueDate(): ?\DateTimeImmutable
	{
		return $this->dueDate;
	}

	public function setDueDate(?\DateTimeImmutable $dueDate): static
	{
		$this->dueDate = $dueDate;
		return $this;
	}

	public function isOverdue(\DateTimeImmutable $today): bool
	{
		return !$this->isCompleted() && $this->dueDate !== null && $this->dueDate < $today->setTime(0, 0);
	}

	public function isDueSoon(\DateTimeImmutable $today): bool
	{
		$today = $today->setTime(0, 0);

		return !$this->isCompleted() && $this->dueDate !== null && $this->dueDate >= $today
			&& $this->dueDate <= $today->modify('+1 day');
	}

	public function getCompletedAt(): ?\DateTimeImmutable
	{
		return $this->completedAt;
	}

	public function isCompleted(): bool
	{
		return $this->completedAt !== null;
	}

	public function setCompleted(bool $completed): static
	{
		$this->completedAt = $completed ? ($this->completedAt ?? new \DateTimeImmutable()) : null;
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

	/** @return Collection<int, Checklist> */
	public function getChecklists(): Collection
	{
		return $this->checklists;
	}

	/** @return array{done: int, total: int} */
	public function getChecklistProgress(): array
	{
		$done = $total = 0;
		foreach ($this->checklists as $checklist) {
			$total += count($checklist->getItems());
			$done += $checklist->countDone();
		}

		return ['done' => $done, 'total' => $total];
	}

	public function getCompletion(): float
	{
		$progress = $this->getChecklistProgress();

		return Progress::completion($this->isCompleted(), $progress['done'], $progress['total']);
	}

	/** @return Collection<int, Attachment> */
	public function getAttachments(): Collection
	{
		return $this->attachments;
	}
}
