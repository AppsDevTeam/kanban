<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities;

/** Příloha tiketu; obsah drží AttachmentStorage pod klíčem `storageKey` */
interface Attachment
{
	public function getId(): ?int;

	public function getTicket(): Ticket;

	public function setTicket(Ticket $ticket): static;

	public function getStorageKey(): string;

	public function setStorageKey(string $storageKey): static;

	public function getName(): string;

	public function setName(string $name): static;

	public function getSize(): int;

	public function setSize(int $size): static;

	public function getContentType(): string;

	public function setContentType(string $contentType): static;

	/** null = autor byl smazán */
	public function getAuthor(): ?Member;

	public function setAuthor(?Member $author): static;

	public function getCreatedAt(): \DateTimeImmutable;

	/** Obrázek se v detailu ukáže jako náhled a stahuje se inline */
	public function isImage(): bool;
}
