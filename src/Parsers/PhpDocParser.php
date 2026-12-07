<?php

namespace Jurager\Documentator\Parsers;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;
use ReflectionMethod;

class PhpDocParser
{
    public function __construct(protected Repository $config) {}

    /**
     * The group of the controller class applies unless the method declares its own.
     */
    public function method(ReflectionMethod $method): array
    {
        $info = $this->parse($method->getDocComment() ?: '');
        $group = $this->parse($method->getDeclaringClass()->getDocComment() ?: '')['group'] ?? null;

        return isset($info['group']) || $group === null ? $info : [...$info, 'group' => $group];
    }

    public function parse(string $comment): array
    {
        $info = [];
        $description = [];
        $presets = [];
        $readingText = true;
        $readingDescription = false;
        $comment = preg_replace('/^\s*\/\*\*|\*\/\s*$/', '', trim($comment));

        foreach (preg_split('/\R/u', $comment) ?: [] as $line) {
            // Indentation and blank lines stay: they carry Markdown lists and paragraphs.
            $line = rtrim(preg_replace('/^\s*\* ?/', '', $line));
            $text = ltrim($line);
            if (! str_starts_with($text, '@')) {
                if ($readingText && ! isset($info['summary'])) {
                    if ($text !== '') {
                        $info['summary'] = $text;
                    }
                } elseif ($readingText || $readingDescription) {
                    $description[] = $line;
                }

                continue;
            }

            [$tag, $value] = array_pad(preg_split('/\s+/u', substr($text, 1), 2), 2, '');
            $tag = strtolower($tag);
            $readingText = false;
            $readingDescription = $tag === 'description';

            switch ($tag) {
                case 'summary':
                case 'group':
                    if ($value !== '') {
                        $info[$tag] = $value;
                    }
                    break;
                case 'resource':
                    if ($value !== '') {
                        $info['resource'] = explode(' ', $value, 2)[0];
                    }
                    break;
                case 'description':
                    if ($value !== '') {
                        $description[] = $value;
                    }
                    break;
                case 'deprecated':
                    $info['deprecated'] = true;
                    break;
                case 'noautoparams':
                    $info['autoParams'] = false;
                    break;
                case 'authenticated':
                case 'unauthenticated':
                    $info['authenticated'] = $tag === 'authenticated';
                    break;
                case 'preset':
                    $presets[] = explode(' ', $value, 2)[0];
                    break;
                case 'response':
                case 'responsefile':
                    if ($response = $this->response($value, $tag === 'responsefile')) {
                        $info['responses'][] = $response;
                    }
                    break;
                default:
                    $key = match ($tag) {
                        'queryparam' => 'queryParams',
                        'bodyparam' => 'bodyParams',
                        'urlparam' => 'urlParams',
                        'header' => 'headers',
                        default => null,
                    };
                    if ($key !== null && $parameter = $this->parameter($value)) {
                        $info[$key][] = $parameter;
                    }
            }
        }

        $definitions = $this->config->get('documentator.presets') ?? [];
        foreach (array_unique($presets) as $name) {
            foreach (['query' => 'queryParams', 'header' => 'headers'] as $location => $key) {
                foreach ($definitions[$name][$location] ?? [] as $definition) {
                    $parameter = $this->parameter($definition);
                    if ($parameter === null || in_array($parameter['name'], array_column($info[$key] ?? [], 'name'), true)) {
                        continue;
                    }
                    $info[$key][] = $parameter;
                }
            }
        }

        $description = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $description)), "\n");
        if ($description !== '') {
            $info['description'] = $description;
        }

        return $info;
    }

    protected function parameter(string $text): ?array
    {
        $parts = preg_split('/\s+/u', trim($text), 4);
        if ($parts[0] === '') {
            return null;
        }

        $flag = strtolower($parts[2] ?? '');
        $description = in_array($flag, ['required', 'optional'], true)
            ? trim($parts[3] ?? '')
            : trim(implode(' ', array_slice($parts, 2)));

        $parameter = [
            'name' => $parts[0],
            'type' => $parts[1] ?? 'string',
            'required' => $flag === 'required',
            'description' => $description,
        ];
        if (preg_match('/^(.*?)\bExample:\s*(.+)$/su', $description, $matches)) {
            $parameter['description'] = trim($matches[1]);
            $example = json_decode(trim($matches[2]));
            $parameter['example'] = json_last_error() === JSON_ERROR_NONE ? $example : trim($matches[2]);
        }

        return $parameter;
    }

    protected function response(string $text, bool $file = false): ?array
    {
        if (! preg_match('/^(?:(\d+)(?:\s+|$))?(.*)$/su', trim($text), $matches) || $matches[0] === '') {
            return null;
        }
        $status = (int) ($matches[1] ?: 200);
        if ($status < 100 || $status > 599) {
            throw new InvalidArgumentException('Response status must be between 100 and 599.');
        }
        if ($matches[2] === '' && ! $file) {
            return ['status' => $status];
        }

        $text = $file ? $this->file($matches[2]) : $matches[2];
        $content = json_decode($text);

        return ['status' => $status, 'content' => json_last_error() === JSON_ERROR_NONE ? $content : $text];
    }

    protected function file(string $path): string
    {
        $path = str_starts_with($path, '/') ? $path : base_path($path);
        if (! is_file($path)) {
            throw new InvalidArgumentException("Response file [{$path}] does not exist.");
        }

        return file_get_contents($path);
    }
}
