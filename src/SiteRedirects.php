<?php

namespace fortytwostudio\siteredirects;

use Craft;
use craft\base\Plugin;
use craft\events\RegisterUrlRulesEvent;
use craft\web\UrlManager;
use fortytwostudio\siteredirects\services\Imports;
use fortytwostudio\siteredirects\services\Redirects;
use yii\base\Event;
use yii\web\Application;

class SiteRedirects extends Plugin
{
    public static SiteRedirects $plugin;
    public bool $hasCpSection = true;

    public function init(): void
    {
        parent::init();
        self::$plugin = $this;

		// Create Custom Alias
		Craft::setAlias('@siteredirects', __DIR__);

        $this->setComponents([
            'redirects' => Redirects::class,
            'imports' => Imports::class,
        ]);

        Event::on(
            UrlManager::class,
            UrlManager::EVENT_REGISTER_CP_URL_RULES,
            function(RegisterUrlRulesEvent $event) {
                $event->rules['site-redirects'] = 'site-redirects/redirects/index';
                $event->rules['site-redirects/new'] = 'site-redirects/redirects/edit';
                $event->rules['site-redirects/<id:\\d+>'] = 'site-redirects/redirects/edit';
                $event->rules['site-redirects/import'] = 'site-redirects/imports/index';
            }
        );

        Event::on(
            Application::class,
            Application::EVENT_BEFORE_REQUEST,
            function() {
                $request = Craft::$app->getRequest();

                if ($request->getIsConsoleRequest() || $request->getIsCpRequest()) {
                    return;
                }

                $path = trim($request->getPathInfo(), '/');
                $site = Craft::$app->getSites()->getCurrentSite();
                $siteId = $site?->id;

                $match = $this->redirects->match($path, $siteId);

                if (!$match || !$match->targetUrl) {
                    return;
                }

                if ($this->isRedirectLoop($request->getAbsoluteUrl(), $match->targetUrl)) {
                    return;
                }

                Craft::$app->getResponse()
                    ->redirect($match->targetUrl, $match->statusCode)
                    ->send();

                Craft::$app->end();
            }
        );
    }

    public function getCpNavItem(): ?array
    {
        $item = parent::getCpNavItem();
		$item = array_merge($item, [
			"icon" => "@siteredirects/icons/navigation.svg",
		]);

        $item['subnav'] = [
            'redirects' => [
                'label' => 'Redirects',
                'url' => 'site-redirects',
            ],
            'import' => [
                'label' => 'Import CSV',
                'url' => 'site-redirects/import',
            ],
        ];

        return $item;
    }

    private function isRedirectLoop(string $currentUrl, string $targetUrl): bool
    {
        $currentPath = trim((string)parse_url($currentUrl, PHP_URL_PATH), '/');
        $targetPath = trim((string)parse_url($targetUrl, PHP_URL_PATH), '/');

        return $currentPath !== '' && $currentPath === $targetPath;
    }
}
