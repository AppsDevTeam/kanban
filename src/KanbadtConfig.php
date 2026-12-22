<?php

declare(strict_types=1);

namespace ADT\Kanbadt;

/** Nastavení knihovny z `kanbadt:` (KanbadtExtension) */
final readonly class KanbadtConfig
{
	/**
	 * @param list<string> $defaultLanes sloupce nového boardu
	 * @param bool $tasks u označení kolegy jde zaškrtnout Založit úkol (úkoly zakládá projekt v událostech)
	 * @param int $maxAttachmentSize v bajtech
	 */
	public function __construct(
		public array $defaultLanes = ['K řešení', 'Rozpracováno', 'Hotovo'],
		public bool $tasks = false,
		public int $maxAttachmentSize = 25 * 1024 * 1024,
	) {
	}
}
