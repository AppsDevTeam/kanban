<?php

declare(strict_types=1);

namespace ADT\Kanbadt\UI\Icons;

use Nette\Utils\Html;

/** Ikona v šablonách komponent ({kbIcon 'plus'}); jména jsou jména Font Awesome */
interface IconRenderer
{
	public function render(string $name): Html;
}
