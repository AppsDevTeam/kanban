<?php

declare(strict_types=1);

namespace ADT\Kanbadt\DI;

use ADT\Kanbadt\KanbadtConfig;
use ADT\Kanbadt\Model\ActivityLog;
use ADT\Kanbadt\Model\Attachments\AttachmentStorage;
use ADT\Kanbadt\Model\Attachments\LocalAttachmentStorage;
use ADT\Kanbadt\Model\BoardService;
use ADT\Kanbadt\Model\EntityClasses;
use ADT\Kanbadt\Model\Orphans;
use ADT\Kanbadt\Model\Progress;
use ADT\Kanbadt\Model\TextFormatter;
use ADT\Kanbadt\Model\TicketService;
use ADT\Kanbadt\Model\Timeline\TimelineBuilder;
use Doctrine\Common\EventManager;
use Doctrine\ORM\Tools\ResolveTargetEntityListener;
use Nette\DI\CompilerExtension;
use Nette\DI\Definitions\ServiceDefinition;
use Nette\DI\InvalidConfigurationException;
use Nette\Schema\Expect;
use Nette\Schema\Schema;

/**
 * Služby KanbADT, mapování rozhraní entit na entity projektu a továrny komponent
 * (docs/architecture.md, Konfigurace).
 *
 * @property-read \stdClass $config
 */
final class KanbadtExtension extends CompilerExtension
{
	private const string ICON_RENDERER = 'ADT\Kanbadt\UI\Icons\IconRenderer';
	private const array ICONS = [
		'svg' => 'ADT\Kanbadt\UI\Icons\SvgIcons',
		'fontawesome' => 'ADT\Kanbadt\UI\Icons\FontAwesomeIcons',
	];
	private const array FACTORIES = [
		'boardControlFactory' => 'ADT\Kanbadt\UI\BoardControlFactory',
		'boardListControlFactory' => 'ADT\Kanbadt\UI\BoardListControlFactory',
	];

	public function getConfigSchema(): Schema
	{
		$entities = [];
		foreach (array_keys(EntityClasses::INTERFACES) as $key) {
			$entities[$key] = Expect::string()->required();
		}

		return Expect::structure([
			'entities' => Expect::structure($entities),
			'attachments' => Expect::structure([
				'directory' => Expect::string()->nullable(),
				'maxSize' => Expect::int(25 * 1024 * 1024)->min(1),
			]),
			'defaultLanes' => Expect::listOf('string')->default(['K řešení', 'Rozpracováno', 'Hotovo'])->mergeDefaults(false),
			'tasks' => Expect::bool(false),
			'icons' => Expect::anyOf(...array_keys(self::ICONS))->default('svg'),
			// Náhrada tříd drobných prvků (kb-btn-ghost, kb-btn-icon, kb-btn-xs, kb-section-title, kb-menu,
			// kb-menu-label, kb-view-switch, kb-form-check, kb-tooltip-title) třídami projektu
			'classes' => Expect::arrayOf('string', 'string')->default([]),
		]);
	}

	public function loadConfiguration(): void
	{
		$builder = $this->getContainerBuilder();
		$config = $this->config;

		$classes = [];
		foreach (EntityClasses::INTERFACES as $key => $interface) {
			$class = $config->entities->$key;
			if (!class_exists($class)) {
				throw new InvalidConfigurationException("Option '{$this->name}› entities› $key': class '$class' does not exist.");
			}
			if (!is_subclass_of($class, $interface)) {
				throw new InvalidConfigurationException("Option '{$this->name}› entities› $key': class '$class' must implement $interface.");
			}
			$classes[$interface] = $class;
		}

		$builder->addDefinition($this->prefix('entityClasses'))
			->setFactory(EntityClasses::class, [$classes]);
		$builder->addDefinition($this->prefix('config'))
			->setFactory(KanbadtConfig::class, [
				'defaultLanes' => $config->defaultLanes,
				'tasks' => $config->tasks,
				'maxAttachmentSize' => $config->attachments->maxSize,
				'classes' => $config->classes,
			]);
		$builder->addDefinition($this->prefix('activityLog'))->setType(ActivityLog::class);
		$builder->addDefinition($this->prefix('boardService'))->setType(BoardService::class);
		$builder->addDefinition($this->prefix('ticketService'))->setType(TicketService::class);
		$builder->addDefinition($this->prefix('progress'))->setType(Progress::class);
		$builder->addDefinition($this->prefix('timelineBuilder'))->setType(TimelineBuilder::class);
		$builder->addDefinition($this->prefix('textFormatter'))->setType(TextFormatter::class);
		$builder->addDefinition($this->prefix('orphans'))->setType(Orphans::class);

		$listener = $builder->addDefinition($this->prefix('resolveTargetEntityListener'))
			->setType(ResolveTargetEntityListener::class)
			->setAutowired(false);
		foreach ($classes as $interface => $class) {
			$listener->addSetup('addResolveTargetEntity', [$interface, $class, []]);
		}

		foreach (self::FACTORIES as $name => $interface) {
			// Komponenty dodává vrstva UI; bez ní (jen model) se továrny neregistrují
			if (interface_exists($interface)) {
				$builder->addFactoryDefinition($this->prefix($name))->setImplement($interface);
			}
		}
	}

	public function beforeCompile(): void
	{
		$builder = $this->getContainerBuilder();
		$config = $this->config;

		if ($builder->findByType(AttachmentStorage::class) === []) {
			if ($config->attachments->directory === null) {
				throw new InvalidConfigurationException(
					"Option '{$this->name}› attachments› directory' is required unless the project registers its own service of type " . AttachmentStorage::class . '.',
				);
			}
			$builder->addDefinition($this->prefix('attachmentStorage'))
				->setFactory(LocalAttachmentStorage::class, [$config->attachments->directory]);
		}

		if (interface_exists(self::ICON_RENDERER) && $builder->findByType(self::ICON_RENDERER) === []) {
			$builder->addDefinition($this->prefix('iconRenderer'))
				->setType(self::ICONS[$config->icons]);
		}

		$listener = $builder->getDefinition($this->prefix('resolveTargetEntityListener'));
		foreach ($builder->findByType(EventManager::class) as $definition) {
			if ($definition instanceof ServiceDefinition) {
				$definition->addSetup('addEventSubscriber', [$listener]);
			}
		}
	}
}
