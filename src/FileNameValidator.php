<?php

namespace Backpack\FileManager;

use Backpack\CRUD\app\Exceptions\FileTypeNotAllowedException;
use Backpack\CRUD\app\Library\Uploaders\Support\FileExtensions;

/**
 * Validates the names of the files elFinder writes (uploaded, created, renamed, copied or extracted),
 * so they can only be stored with an allowed extension.
 *
 * It is used as the elFinder `acceptedName` option, and also runs the validator it replaces.
 */
class FileNameValidator
{
    /**
     * @param  string|callable|null  $validator  the `acceptedName` regex or callable configured by the developer.
     * @param  array|null  $allowedExtensions  null to use the default allowed extensions.
     */
    public function __construct(
        private mixed $validator = null,
        private ?array $allowedExtensions = null,
    ) {
    }

    public function __invoke($name): bool
    {
        if (! is_string($name) || ! self::passes($this->validator ?: self::defaultValidator(), $name)) {
            return false;
        }

        // on Windows, `file.php::$DATA` writes to `file.php`
        $names = array_unique([$name, explode(':', $name)[0]]);

        try {
            foreach ($names as $fileName) {
                FileExtensions::ensureFileNameIsAllowed($fileName, $this->allowedExtensions);
            }
        } catch (FileTypeNotAllowedException) {
            return false;
        }

        return true;
    }

    /**
     * The name validator elFinder's LocalFileSystem driver uses when none is configured.
     */
    public static function defaultValidator(): string
    {
        return DIRECTORY_SEPARATOR === '/'
            ? '/^[^\.\/\x00][^\/\x00]*$/'
            : '/^[^\.\/\x00\\\:*?"<>|][^\/\x00\\\:*?"<>|]*$/';
    }

    /**
     * Run a validator the same way elFinder does.
     */
    private static function passes(mixed $validator, string $name): bool
    {
        if (is_callable($validator)) {
            return (bool) call_user_func($validator, $name);
        }

        if (is_string($validator) && @preg_match($validator, '') !== false) {
            return (bool) preg_match($validator, $name);
        }

        return true;
    }
}
