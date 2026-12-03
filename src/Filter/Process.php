<?php

declare(strict_types=1);

namespace WebLoader\Filter;

use RuntimeException;


/**
 * Simple process wrapper
 *
 * @author Patrik Votoček
 * @license MIT
 */
class Process
{
	/** @param array<string, string> $env */
	public static function run(
		string $cmd,
		?string $stdin = null,
		?string $cwd = null,
		?array $env = null,
	): string
	{
		// temporary files instead of pipes: with pipes, a process writing more than the pipe buffer
		// to one stream while we write or read another one blocks both sides forever
		$stdinFile = self::createTempFile();
		$stdoutFile = self::createTempFile();
		$stderrFile = self::createTempFile();

		if ($stdin !== null && $stdin !== '') {
			fwrite($stdinFile, $stdin . PHP_EOL);
			rewind($stdinFile);
		}

		$pipes = [];
		$proc = proc_open($cmd, [0 => $stdinFile, 1 => $stdoutFile, 2 => $stderrFile], $pipes, $cwd, $env);

		if ($proc === false) {
			throw new RuntimeException('Proc open failed');
		}

		$code = proc_close($proc);

		rewind($stdoutFile);
		rewind($stderrFile);
		$stdout = (string) stream_get_contents($stdoutFile);
		$stderr = (string) stream_get_contents($stderrFile);
		fclose($stdinFile);
		fclose($stdoutFile);
		fclose($stderrFile);

		if ($code !== 0) {
			throw new RuntimeException($stderr, $code);
		}

		return $stdout;
	}


	/** @return resource */
	private static function createTempFile()
	{
		$file = tmpfile();
		if ($file === false) {
			throw new RuntimeException('Unable to create a temporary file.');
		}

		return $file;
	}
}
