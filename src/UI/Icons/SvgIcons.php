<?php

declare(strict_types=1);

namespace ADT\Kanbadt\UI\Icons;

use Nette\Utils\Html;

/** Vestavěné ikony bez závislostí - jednoduché tahové kresby ve viewBoxu 24 × 24 */
final class SvgIcons implements IconRenderer
{
	/** @var array<string, string> obsah elementu svg */
	private const array ICONS = [
		'plus' => '<path d="M12 5v14M5 12h14"/>',
		'xmark' => '<path d="M6 6l12 12M18 6L6 18"/>',
		'ellipsis' => '<circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/>',
		'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
		'comment' => '<path d="M4 5h16v11H9l-5 4z"/>',
		'square-check' => '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 12l3 3 5-6"/>',
		'paperclip' => '<path d="M20 11l-8 8a5 5 0 0 1-7-7l9-9a3.5 3.5 0 0 1 5 5l-9 9a2 2 0 0 1-3-3l8-8"/>',
		'tag' => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.5"/>',
		'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4.5 4-6.5 8-6.5s7 2 8 6.5"/>',
		'align-left' => '<path d="M4 6h16M4 10h10M4 14h16M4 18h10"/>',
		'trash' => '<path d="M4 7h16M10 3h4M6 7l1 14h10l1-14M10 11v6M14 11v6"/>',
		'link' => '<path d="M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1"/><path d="M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1"/>',
		'download' => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
		'chevron-down' => '<path d="M6 9l6 6 6-6"/>',
		'check' => '<path d="M5 12l5 5 9-10"/>',
		'circle-check' => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
		'gear' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/>',
		'video' => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="M16 10l5-3v10l-5-3z"/>',
		'table-columns' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16M15 4v16"/>',
		'chart-gantt' => '<path d="M3 3v18h18M7 7h6M10 11h7M8 15h5"/>',
		'calendar-day' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/><rect x="7" y="13" width="4" height="4"/>',
		'pen' => '<path d="M4 20l1-5L16 4l4 4L9 19z"/><path d="M13 7l4 4"/>',
		'ticket' => '<path d="M3 7h18v3a2 2 0 0 0 0 4v3H3v-3a2 2 0 0 0 0-4z"/><path d="M14 7v10" stroke-dasharray="2 2"/>',
		'table-cells-large' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M12 3v18M3 12h18"/>',
	];

	public function render(string $name, ?bool $solid = null): Html
	{
		$svg = Html::el('svg', [
			'class' => 'kb-icon kb-icon-' . $name,
			'viewBox' => '0 0 24 24',
			'width' => 16,
			'height' => 16,
			'fill' => 'none',
			'stroke' => 'currentColor',
			'stroke-width' => 2,
			'stroke-linecap' => 'round',
			'stroke-linejoin' => 'round',
			'aria-hidden' => 'true',
			'focusable' => 'false',
		]);

		return $svg->setHtml(self::ICONS[$name] ?? self::ICONS['ellipsis']);
	}
}
