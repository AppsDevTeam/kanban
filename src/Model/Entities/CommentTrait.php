<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use ADT\DoctrineAnonymization\AnonymizationType;
use ADT\DoctrineAnonymization\Attributes\Anonymize;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Sloupce a metody komentáře tiketu (rozhraní Comment) */
trait CommentTrait
{
	#[ORM\ManyToOne(targetEntity: Ticket::class)]
	#[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
	protected Ticket $ticket;

	#[ORM\ManyToOne(targetEntity: Member::class)]
	#[ORM\JoinColumn(name: 'created_by_id', nullable: false)]
	protected Member $author;

	#[ORM\Column(type: 'text')]
	#[Anonymize(AnonymizationType::NOTE)]
	protected string $text;

	#[ORM\Column(type: 'datetime_immutable')]
	protected \DateTimeImmutable $createdAt;

	/** Kdy autor komentář naposledy upravil (u komentáře „upraveno“) */
	#[ORM\Column(type: 'datetime_immutable', nullable: true)]
	protected ?\DateTimeImmutable $editedAt = null;

	/** @var Collection<int, Member> */
	#[ORM\ManyToMany(targetEntity: Member::class)]
	#[ORM\JoinTable(name: 'kanbadt_comment_mention')]
	#[ORM\JoinColumn(onDelete: 'CASCADE')]
	#[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
	protected Collection $mentions;

	public function __construct()
	{
		$this->initComment();
	}

	protected function initComment(): void
	{
		$this->mentions = new ArrayCollection();
		$this->createdAt = new \DateTimeImmutable();
	}

	public function getTicket(): Ticket
	{
		return $this->ticket;
	}

	public function setTicket(Ticket $ticket): static
	{
		$this->ticket = $ticket;
		return $this;
	}

	public function getAuthor(): Member
	{
		return $this->author;
	}

	public function setAuthor(Member $author): static
	{
		$this->author = $author;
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

	public function getCreatedAt(): \DateTimeImmutable
	{
		return $this->createdAt;
	}

	public function getEditedAt(): ?\DateTimeImmutable
	{
		return $this->editedAt;
	}

	public function setEditedAt(?\DateTimeImmutable $editedAt): static
	{
		$this->editedAt = $editedAt;
		return $this;
	}

	/** @return Collection<int, Member> */
	public function getMentions(): Collection
	{
		return $this->mentions;
	}

	public function addMention(Member $member): static
	{
		if (!$this->mentions->contains($member)) {
			$this->mentions->add($member);
		}
		return $this;
	}
}
