<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model\Entities\Enums;

/**
 * Barva štítku - paleta jako v Trellu. Na stránku jde jako `data-kb-label-color` a CSS proměnnou
 * ji nastaví JS (inline style v šablonách nepíšeme kvůli CSP).
 */
enum LabelColor: string
{
	case GREEN = 'green';
	case YELLOW = 'yellow';
	case ORANGE = 'orange';
	case RED = 'red';
	case PURPLE = 'purple';
	case BLUE = 'blue';
	case SKY = 'sky';
	case LIME = 'lime';
	case PINK = 'pink';
	case GREY = 'grey';

	/** Štítky nového boardu (bez názvu, jako v Trellu) */
	public const array DEFAULTS = [self::GREEN, self::YELLOW, self::ORANGE, self::RED, self::PURPLE, self::BLUE];

	public function label(): string
	{
		return match ($this) {
			self::GREEN => 'Zelená',
			self::YELLOW => 'Žlutá',
			self::ORANGE => 'Oranžová',
			self::RED => 'Červená',
			self::PURPLE => 'Fialová',
			self::BLUE => 'Modrá',
			self::SKY => 'Azurová',
			self::LIME => 'Limetková',
			self::PINK => 'Růžová',
			self::GREY => 'Šedá',
		};
	}

	public function hex(): string
	{
		return match ($this) {
			self::GREEN => '#4BCE97',
			self::YELLOW => '#F5CD47',
			self::ORANGE => '#FEA362',
			self::RED => '#F87168',
			self::PURPLE => '#9F8FEF',
			self::BLUE => '#579DFF',
			self::SKY => '#6CC3E0',
			self::LIME => '#94C748',
			self::PINK => '#E774BB',
			self::GREY => '#8590A2',
		};
	}
}
