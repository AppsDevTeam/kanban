<?php

declare(strict_types=1);

namespace ADT\Kanbadt\UI\Icons;

use Nette\Utils\Html;

/** Ikony Font Awesome projektu (font a třídy dodává projekt) */
final class FontAwesomeIcons implements IconRenderer
{
	private const array SOLID = ['check', 'circle-check', 'video'];

	public function render(string $name, ?bool $solid = null): Html
	{
		$style = ($solid ?? in_array($name, self::SOLID, true)) ? 'fa-solid' : 'fa-regular';

		return Html::el('i', ['class' => "kb-icon $style fa-$name", 'aria-hidden' => 'true']);
	}
}
