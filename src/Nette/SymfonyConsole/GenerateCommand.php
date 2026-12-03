<?php

declare(strict_types=1);

namespace WebLoader\Nette\SymfonyConsole;

use Nette\DI\Container;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use WebLoader\Compiler;


/**
 * Generate Command
 */
#[AsCommand(name: 'webloader:generate', description: 'Generate files.')]
class GenerateCommand extends Command
{
	/** @var Compiler[] */
	private array $compilers = [];


	public function __construct(Container $container)
	{
		parent::__construct();

		foreach ($container->findByType(Compiler::class) as $compilerName) {
			$compiler = $container->getService($compilerName);
			if ($compiler instanceof Compiler) {
				$this->compilers[$compilerName] = $compiler;
			}
		}
	}


	protected function configure(): void
	{
		$this->addOption('force', 'f', InputOption::VALUE_NONE, 'Generate even if not modified.');
	}


	protected function execute(InputInterface $input, OutputInterface $output): int
	{
		$force = (bool) $input->getOption('force');
		$noFiles = true;
		foreach ($this->compilers as $compiler) {
			$debugging = $compiler->isDebugging();
			if ($force) {
				$compiler->enableDebugging(); // debugging mode always regenerates the file
			}

			try {
				$file = $compiler->generate();
			} finally {
				$compiler->enableDebugging($debugging);
			}

			if ($file !== null) {
				$output->writeln($file->getFileName());
				$noFiles = false;
			}
		}

		if ($noFiles) {
			$output->writeln('No files generated.');
			return 1;
		}

		return 0;
	}
}
