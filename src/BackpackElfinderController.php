<?php

namespace Backpack\FileManager;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

class BackpackElfinderController extends \Barryvdh\Elfinder\ElfinderController
{
    public function showPopup($input_id)
    {
        $mimes = request('mimes');

        if (config('elfinder.encrypt_mimes', true)) {
            if (! isset($mimes)) {
                Log::error('Someone attempted to tamper with mime types in elfinder popup. The attempt was blocked.');
                abort(403, 'Unauthorized action.');
            }

            try {
                $mimes = Crypt::decrypt(urldecode($mimes));
            } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
                Log::error('Someone attempted to tamper with mime types in elfinder popup. The attempt was blocked.');
                abort(403, 'Unauthorized action.');
            }
        } else {
            $mimes = $mimes ? json_decode(urldecode($mimes), true) : '';
        }

        if (! empty($mimes)) {
            request()->merge(['mimes' => urlencode(json_encode($mimes, JSON_UNESCAPED_SLASHES))]);
        } else {
            request()->merge(['mimes' => '']);
        }

        return $this->app['view']
            ->make('backpack.filemanager::standalonepopup')
            ->with($this->getViewVars())
            ->with(compact('input_id'));
    }

    public function showIndex()
    {
        return $this->app['view']
            ->make('backpack.filemanager::elfinder')
            ->with($this->getViewVars());
    }

    public function showConnector()
    {
        $config = $this->app['config'];
        $allowedExtensions = $config->get('elfinder.allowed_upload_extensions');
        $rootOptions = (array) $config->get('elfinder.root_options', []);

        $config->set('elfinder.root_options', $this->withFileNameValidation($rootOptions, $allowedExtensions));

        // roots and disks that define their own `acceptedName` override the one in `root_options`
        foreach (['roots', 'disks'] as $key) {
            $roots = $config->get('elfinder.'.$key);

            if (! is_array($roots)) {
                continue;
            }

            foreach ($roots as $name => $root) {
                if (is_array($root) && array_key_exists('acceptedName', $root)) {
                    $roots[$name] = $this->withFileNameValidation($root, $allowedExtensions, $rootOptions);
                }
            }

            $config->set('elfinder.'.$key, $roots);
        }

        return parent::showConnector();
    }

    /**
     * Make elFinder validate file names with the FileNameValidator, keeping the configured validator.
     */
    protected function withFileNameValidation(array $options, ?array $allowedExtensions, array $rootOptions = []): array
    {
        $validator = $options['acceptedName'] ?? null;

        if ($validator instanceof FileNameValidator) {
            return $options;
        }

        // elFinder validates folder names with `acceptedName` when no `acceptedDirname` is set.
        // Folder names keep using the configured validator, the extension rules are only for files.
        if (empty($options['acceptedDirname']) && empty($rootOptions['acceptedDirname'])) {
            $options['acceptedDirname'] = $validator ?: FileNameValidator::defaultValidator();
        }

        $options['acceptedName'] = new FileNameValidator($validator, $allowedExtensions);

        return $options;
    }

    protected function getViewVars()
    {
        $dir = 'packages/barryvdh/'.$this->package;
        $locale = str_replace('-', '_', $this->app->config->get('app.locale'));

        if (! file_exists(base_path("vendor/studio-42/elfinder/js/i18n/elfinder.{$locale}.js"))) {
            $locale = false;
        }

        $csrf = true;

        return compact('dir', 'locale', 'csrf');
    }
}
