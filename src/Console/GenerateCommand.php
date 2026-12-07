<?php

namespace Jurager\Documentator\Console;

use ErrorException;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Routing\Route;
use InvalidArgumentException;
use JsonException;
use Jurager\Documentator\Contracts\ResponseFormat;
use Jurager\Documentator\Documentator;
use Jurager\Documentator\Formats\JsonApiFormat;
use Jurager\Documentator\Formats\SimpleFormat;
use RuntimeException;
use Symfony\Component\Console\Terminal;

class GenerateCommand extends Command implements Isolatable
{
    protected $signature = 'documentator:generate
                            {--output= : Override output path}
                            {--format= : Response format class, simple, or json-api}';

    protected $description = 'Generate the OpenAPI specification';

    protected const METHOD_COLORS = ['get' => 'blue', 'post' => 'yellow', 'put' => 'yellow', 'patch' => 'yellow', 'delete' => 'red'];

    public function handle(Filesystem $files): int
    {
        $this->laravel->setLocale($this->laravel['config']->get('documentator.locale') ?? $this->laravel->getLocale());

        try {
            $format = $this->laravel->make(ResponseFormat::class, ['format' => $this->option('format')]);
            $documentator = $this->laravel->make(Documentator::class, ['format' => $format]);
            $specification = $this->generate($documentator);
            $path = $this->outputPath();

            $size = $this->writeSpecification($files, $path, $specification);
            $this->displayResult($documentator, $format, $specification, $path, $size);

            return self::SUCCESS;
        } catch (JsonException $exception) {
            $this->components->error('JSON error: '.$exception->getMessage());
        } catch (InvalidArgumentException|RuntimeException|ErrorException $exception) {
            $this->components->error($exception->getMessage());
        }

        return self::FAILURE;
    }

    protected function generate(Documentator $documentator): array
    {
        if ($this->output->isVerbose()) {
            $this->newLine();
        }

        return $documentator->generate(progress: function (Route $route, string $path, array $methods): void {
            if (! $this->output->isVerbose()) {
                return;
            }

            $this->displayRoute($route, $path, $methods);
        });
    }

    protected function displayRoute(Route $route, string $path, array $methods): void
    {
        $verbs = strtoupper(implode('|', $methods));
        $labels = array_map(fn (string $method) => '<fg='.(self::METHOD_COLORS[strtolower($method)] ?? 'gray').'>'.strtoupper($method).'</>', $methods);
        $padding = str_repeat(' ', max(1, 10 - mb_strlen($verbs)));
        $action = $this->action($route);
        $dots = max(3, min(150, (new Terminal)->getWidth()) - mb_strlen($verbs.$padding.$path.$action) - 6);

        $this->line('  '.implode('<fg=gray>|</>', $labels).$padding.$path.' <fg=gray>'.str_repeat('.', $dots).' '.$action.'</>');
    }

    protected function action(Route $route): string
    {
        $action = $route->getActionName();

        return $action === 'Closure' ? 'Closure' : class_basename($action);
    }

    protected function outputPath(): string
    {
        $output = config('documentator.output');

        if (! is_array($output) || ! is_string($output['path'] ?? null)) {
            throw new InvalidArgumentException('Configure output.path and output.pretty_print in documentator.php.');
        }

        $path = $this->option('output') ?: $output['path'];

        if (str_starts_with($path, '/') || preg_match('#^(?:[A-Za-z]:[/\\\\]|\\\\\\\\)#', $path)) {
            return $path;
        }

        return base_path($path);
    }

    protected function writeSpecification(Filesystem $files, string $path, array $specification): int
    {
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

        if (config('documentator.output.pretty_print') ?? true) {
            $flags |= JSON_PRETTY_PRINT;
        }

        $json = json_encode($specification, $flags);

        $files->ensureDirectoryExists(dirname($path));

        $files->replace($path, $json);

        return strlen($json);
    }

    protected function displayResult(Documentator $documentator, ResponseFormat $format, array $specification, string $path, int $size): void
    {
        $count = $documentator->getProcessedCount();
        $info = $specification['info'] ?? [];

        $this->newLine();
        $this->components->info('OpenAPI specification generated');

        $this->components->twoColumnDetail('API', ($info['title'] ?? 'API').' <fg=gray>v'.($info['version'] ?? '1.0.0').'</>');
        $this->components->twoColumnDetail('OpenAPI', (string) ($specification['openapi'] ?? '3.0.3'));
        $this->components->twoColumnDetail('Format', $this->formatName($format));
        $this->components->twoColumnDetail('Routes', (string) $count);
        $this->components->twoColumnDetail('Operations', (string) $this->operations($specification));
        $this->components->twoColumnDetail('Schemas', (string) count((array) ($specification['components']['schemas'] ?? [])));
        $this->components->twoColumnDetail('Tags', (string) count($specification['tags'] ?? []));
        $this->components->twoColumnDetail('Output', $this->displayPath($path).' <fg=gray>('.$this->size($size).')</>');
        $this->newLine();

        if ($count === 0) {
            $this->components->warn('No routes were found matching your configuration. Check routes.include and routes.exclude.');
        }

        $this->displayWarnings($documentator->warnings());
    }

    protected function displayWarnings(array $warnings): void
    {
        if ($warnings === []) {
            return;
        }

        $total = count($warnings).' '.(count($warnings) === 1 ? 'warning' : 'warnings');

        if (! $this->output->isVerbose()) {
            $this->components->warn("{$total} while reading the sources. Run with -v to see them.");

            return;
        }

        $this->components->warn("{$total} while reading the sources:");

        foreach ($warnings as $warning) {
            [$source, $reason] = array_pad(explode(': ', $warning, 2), 2, '');
            $this->line("  <fg=yellow>•</> {$source}");
            if ($reason !== '') {
                $this->line("    <fg=gray>{$reason}</>");
            }
        }
    }

    protected function formatName(ResponseFormat $format): string
    {
        return match ($format::class) {
            JsonApiFormat::class => 'json-api',
            SimpleFormat::class => 'simple',
            default => $format::class,
        };
    }

    protected function operations(array $specification): int
    {
        return array_sum(array_map('count', (array) ($specification['paths'] ?? [])));
    }

    protected function displayPath(string $path): string
    {
        return str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
    }

    protected function size(int $bytes): string
    {
        return match (true) {
            $bytes >= 1048576 => round($bytes / 1048576, 1).' MB',
            $bytes >= 1024 => round($bytes / 1024, 1).' KB',
            default => "{$bytes} B",
        };
    }
}
