<?php

declare(strict_types=1);

namespace ADT\Kanbadt\UI;

use ADT\Kanbadt\KanbadtConfig;
use ADT\Kanbadt\Model\Entities\Member;
use ADT\Kanbadt\UI\Icons\IconRenderer;
use Nette\Application\BadRequestException;
use Nette\Application\UI\Control;
use Nette\Application\UI\Template;
use Nette\Http\IRequest;

/**
 * Společný základ komponent KanbADT: funkce šablon (kbIcon, kbInitials), hlášky a čtení POST.
 * Měnící signály posílá JS jako POST (data-kb-ajax), pole formulářů jsou v těle bez prefixu komponenty.
 */
abstract class BaseControl extends Control
{
	/**
	 * Hláška pro uživatele; bez posluchače jde u AJAXu do payloadu kbMessages, jinak do flashMessage() presenteru
	 *
	 * @var array<callable(string, string): void>
	 */
	public array $onMessage = [];

	protected bool $viewSwitch = true;

	public function __construct(
		protected readonly Member $currentMember,
		protected readonly IconRenderer $icons,
		protected readonly IRequest $httpRequest,
		protected readonly KanbadtConfig $config,
	) {
	}

	/** Přepínač pohledu v liště komponenty; false = projekt kreslí vlastní (třeba s dalším pohledem) */
	public function setViewSwitch(bool $viewSwitch): static
	{
		$this->viewSwitch = $viewSwitch;
		return $this;
	}

	protected function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate($class);
		if ($template instanceof \Nette\Bridges\ApplicationLatte\Template) {
			$template->addFunction('kbIcon', fn (string $name, ?bool $solid = null) => $this->icons->render($name, $solid));
			$template->addFunction('kbInitials', self::initials(...));
			$template->addFunction('kbSortMembers', self::sortMembers(...));
			$template->addFunction('kbFileSize', self::fileSize(...));
			$template->addFunction('kbClass', $this->config->getClass(...));
		}

		return $template;
	}

	/** Iniciály pro avatar bez obrázku - první písmeno prvního a posledního slova jména */
	public static function initials(string $name): string
	{
		$words = preg_split('~\s+~u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
		$first = mb_substr($words[0], 0, 1);
		$last = count($words) > 1 ? mb_substr($words[count($words) - 1], 0, 1) : '';

		return mb_strtoupper($first . $last);
	}

	/** Velikost přílohy: pod 1 MB v kB (malý soubor by jinak ukázal „0,0 MB“) */
	public static function fileSize(int $bytes): string
	{
		return $bytes < 1024 * 1024
			? max(1, (int) round($bytes / 1024)) . ' kB'
			: number_format($bytes / 1024 / 1024, 1, ',', ' ') . ' MB';
	}

	/**
	 * Členové podle jména - kolekce entit je bez řazení (knihovna nezná sloupce uživatele projektu)
	 *
	 * @param iterable<Member> $members
	 * @return list<Member>
	 */
	public static function sortMembers(iterable $members): array
	{
		$list = is_array($members) ? array_values($members) : iterator_to_array($members, false);
		$collator = class_exists(\Collator::class) ? new \Collator('cs_CZ') : null;
		usort($list, fn (Member $a, Member $b): int => $collator !== null
			? (int) $collator->compare($a->getMemberName(), $b->getMemberName())
			: strcasecmp($a->getMemberName(), $b->getMemberName()));

		return $list;
	}

	/** @param 'success'|'info'|'warning'|'danger' $type */
	protected function message(string $text, string $type = 'info'): void
	{
		if ($this->onMessage !== []) {
			foreach ($this->onMessage as $handler) {
				$handler($text, $type);
			}
			return;
		}
		$presenter = $this->getPresenter();
		if ($presenter->isAjax()) {
			$payload = $presenter->getPayload();
			$payload->kbMessages = [...($payload->kbMessages ?? []), ['type' => $type, 'text' => $text]];
			return;
		}
		$presenter->flashMessage($text, $type);
	}

	protected function isAjax(): bool
	{
		return $this->getPresenter()->isAjax();
	}

	protected function sendPayload(): never
	{
		$this->getPresenter()->sendPayload();
	}

	/**
	 * Záznam z rozsahu komponenty, jinak 404
	 *
	 * @template T of object
	 * @param T|null $entity
	 * @return T
	 */
	protected function found(?object $entity): object
	{
		if ($entity === null) {
			throw new BadRequestException();
		}

		return $entity;
	}

	protected function postedText(string $name, int $maxLength): string
	{
		return mb_substr(trim((string) $this->httpRequest->getPost($name)), 0, $maxLength);
	}

	protected function postedInt(string $name): int
	{
		return (int) $this->httpRequest->getPost($name);
	}

	protected function postedDate(string $name): ?\DateTimeImmutable
	{
		$value = (string) $this->httpRequest->getPost($name);
		$date = $value !== '' ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;

		return $date !== false ? $date : null;
	}

	/** @return list<int> */
	protected function postedIds(string $name): array
	{
		$values = $this->httpRequest->getPost($name);

		return array_values(array_unique(array_map('intval', is_array($values) ? $values : [])));
	}

	/** Bez JS přesměrovat (F5 neodešle formulář znovu), s AJAXem překreslit snippety */
	protected function redrawOrRedirect(string ...$snippets): void
	{
		if (!$this->isAjax()) {
			$this->redirect('this');
		}
		foreach ($snippets as $snippet) {
			$this->redrawControl($snippet);
		}
	}

	protected function getCurrentMemberId(): int
	{
		return (int) $this->currentMember->getId();
	}
}
