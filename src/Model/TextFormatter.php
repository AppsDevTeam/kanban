<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Model;

use ADT\Kanbadt\Model\Entities\Member;
use Nette\Utils\Html;

/**
 * Text popisu a komentáře tiketu do HTML: escapovaný, s odkazy a zalomením řádků, označení
 * kolegů (@Jméno) zvýrazněné. Markdown záměrně ne - jen čistý text.
 */
final class TextFormatter
{
	/** @param iterable<Member> $mentions označení komentáře (Comment::getMentions()) */
	public function format(string $text, iterable $mentions = []): Html
	{
		$html = htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$html = (string) preg_replace_callback(
			'~https?://[^\s<]+~u',
			function (array $match): string {
				// Interpunkce za odkazem do odkazu nepatří
				$url = rtrim($match[0], '.,;:)');

				return sprintf('<a href="%s" target="_blank" rel="noopener noreferrer">%1$s</a>', $url) . substr($match[0], strlen($url));
			},
			$html,
		);
		foreach ($mentions as $member) {
			$name = '@' . htmlspecialchars($member->getMemberName(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
			$html = str_replace($name, '<span class="kb-mention">' . $name . '</span>', $html);
		}

		return Html::fromHtml(nl2br($html, false));
	}
}
