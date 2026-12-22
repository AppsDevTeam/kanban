<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Attachments;

use Nette\Http\FileUpload;
use Nette\Utils\FileSystem;
use Nette\Utils\Random;

/**
 * Přílohy v adresáři na disku (mimo veřejný web). Klíč je náhodný a bez přípony - název souboru
 * od uživatele zůstává jen v entitě, na disk se nedostane.
 */
final class LocalAttachmentStorage implements AttachmentStorage
{
	private const string KEY_PATTERN = '~^\d{4}/\d{2}/[a-z0-9]{32}$~';

	public function __construct(
		private readonly string $directory,
	) {
	}

	public function store(FileUpload $upload): string
	{
		if (!$upload->isOk()) {
			throw new AttachmentRejectedException('Soubor se nepodařilo nahrát. Zkuste to znovu.');
		}
		$key = date('Y/m') . '/' . Random::generate(32);
		$upload->move($this->directory . '/' . $key);

		return $key;
	}

	public function getPath(string $key): ?string
	{
		if (!preg_match(self::KEY_PATTERN, $key)) {
			return null;
		}
		$path = $this->directory . '/' . $key;

		return is_file($path) ? $path : null;
	}

	public function delete(string $key): void
	{
		$path = $this->getPath($key);
		if ($path !== null) {
			FileSystem::delete($path);
		}
	}
}
