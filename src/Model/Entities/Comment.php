<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

use Doctrine\Common\Collections\Collection;

/** Komentář k tiketu; označení kolegů (@Jméno) je v textu, komu patří, drží `mentions` */
interface Comment
{
	public function getId(): ?int;

	public function getTicket(): Ticket;

	public function setTicket(Ticket $ticket): static;

	public function getAuthor(): Member;

	public function setAuthor(Member $author): static;

	public function getText(): string;

	public function setText(string $text): static;

	public function getCreatedAt(): \DateTimeImmutable;

	public function getEditedAt(): ?\DateTimeImmutable;

	public function setEditedAt(?\DateTimeImmutable $editedAt): static;

	/** @return Collection<int, Member> */
	public function getMentions(): Collection;

	public function addMention(Member $member): static;
}
