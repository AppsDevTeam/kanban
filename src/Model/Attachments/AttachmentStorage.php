<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Attachments;

use Nette\Http\FileUpload;

/**
 * Úložiště obsahu příloh tiketů. Výchozí je LocalAttachmentStorage; projekt s vlastním úložištěm
 * (antivirus, sdílený disk) zaregistruje službu tohoto typu.
 */
interface AttachmentStorage
{
	/**
	 * Uloží nahraný soubor a vrátí klíč, pod kterým ho najde getPath()
	 *
	 * @throws AttachmentRejectedException soubor nejde přijmout (hláška pro uživatele)
	 */
	public function store(FileUpload $upload): string;

	/** Cesta k souboru na disku; null = soubor chybí */
	public function getPath(string $key): ?string;

	public function delete(string $key): void;
}
