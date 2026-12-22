<?php

declare(strict_types=1);

namespace ADT\Kanbadt\Tests\Fixtures;

use Nette\Application\Request as AppRequest;
use Nette\Application\Response;
use Nette\Application\Responses\TextResponse;
use Nette\Http\FileUpload;
use Nette\Http\Request;
use Nette\Http\UrlScript;

/**
 * Jeden požadavek na TestPresenter jako z prohlížeče: parametry v adrese, POST, AJAX
 * a cookie same-site (bez ní Nette signál odmítne jako CSRF)
 */
final class AppRunner
{
	/** @var array<string, mixed> */
	public const array CONFIG = [
		'application' => ['mapping' => ['*' => 'ADT\Kanbadt\Tests\Fixtures\*Presenter']],
		'routing' => ['routes' => ['<presenter>/<action>' => 'Test:default']],
	];

	public function __construct(
		private readonly Scenario $scenario,
	) {
	}

	/**
	 * @param array<string, mixed> $query
	 * @param array<string, mixed> $post
	 * @param array<string, FileUpload|list<FileUpload>> $files
	 */
	public function run(string $action, array $query = [], array $post = [], bool $ajax = false, array $files = []): Response
	{
		$container = $this->scenario->container;
		$url = (new UrlScript('https://example.com/test/' . $action, '/'))->withQuery($query);
		$httpRequest = new Request(
			$url,
			$post,
			$files,
			['_nss' => '1'],
			$ajax ? ['x-requested-with' => 'XMLHttpRequest'] : [],
			$post !== [] || $files !== [] ? 'POST' : 'GET',
		);
		$container->removeService('http.request');
		$container->addService('http.request', $httpRequest);

		$presenter = new TestPresenter();
		$container->callInjects($presenter);
		$presenter->autoCanonicalize = false;

		return $presenter->run(new AppRequest('Test', $httpRequest->getMethod(), ['action' => $action, ...$query], $post, $files));
	}

	public static function html(Response $response): string
	{
		if (!$response instanceof TextResponse) {
			throw new \LogicException('Očekávaná stránka, přišlo ' . $response::class);
		}
		$source = $response->getSource();

		return $source instanceof \Nette\Application\UI\Template ? $source->renderToString() : (string) $source;
	}
}
