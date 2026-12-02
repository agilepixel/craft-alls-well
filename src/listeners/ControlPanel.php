<?php

namespace AgilePixel\CraftAllsWell\listeners;

use AgilePixel\CraftAllsWell\controllers\ConnectionController;
use AgilePixel\CraftAllsWell\craft\Afterwards;
use AgilePixel\CraftAllsWell\craft\Wiring;
use AgilePixel\CraftAllsWell\utilities\AllsWellUtility;
use Craft;
use craft\events\RegisterComponentTypesEvent;
use craft\events\RegisterCpAlertsEvent;
use craft\events\RegisterUrlRulesEvent;
use craft\helpers\Cp;
use craft\helpers\Html;
use craft\services\Utilities;
use craft\web\UrlManager;
use Throwable;
use yii\base\Event;

/**
 * What the plugin adds to the control panel.
 */
final class ControlPanel
{
    private function __construct() {}

    /**
     * Not only in the control panel: wherever permissions are saved, Craft
     * drops those of a utility it doesn't know.
     */
    public static function register(): void
    {
        Event::on(Utilities::class, Utilities::EVENT_REGISTER_UTILITIES, function (RegisterComponentTypesEvent $event): void {
            $event->types[] = AllsWellUtility::class;
        });
    }

    public static function listen(): void
    {
        Event::on(UrlManager::class, UrlManager::EVENT_REGISTER_CP_URL_RULES, function (RegisterUrlRulesEvent $event): void {
            $event->rules[ConnectionController::RETURN_ROUTE] = 'alls-well/connection/return';
        });
        Event::on(Cp::class, Cp::EVENT_REGISTER_ALERTS, function (RegisterCpAlertsEvent $event): void {
            $alert = self::alert();
            if ($alert !== null) {
                $event->alerts[] = $alert;
            }
        });
    }

    /**
     * For administrators, on every page but the screen, which says it itself.
     */
    private static function alert(): ?string
    {
        try {
            $wiring = new Wiring;
            Afterwards::do('web', $wiring->sawWeb(...));

            if (! Craft::$app->getUser()->getIsAdmin() || self::page() === 'utilities/'.AllsWellUtility::id()) {
                return null;
            }

            $alert = $wiring->alert();
        } catch (Throwable) {
            return null;
        }

        return $alert === null ? null : Html::tag(
            'span',
            self::withCode($alert).' '.Html::a("Open All's Well", AllsWellUtility::url(), ['class' => ['go', 'nowrap']]),
            ['lang' => 'en', 'dir' => 'ltr'],
        );
    }

    /**
     * The page the alerts are for, which asks for them itself when Craft has to look something up first.
     */
    private static function page(): ?string
    {
        $request = Craft::$app->getRequest();
        $asked = $request->getIsActionRequest() ? $request->getBodyParam('path') : $request->getPathInfo();

        return is_string($asked) ? trim($asked, '/') : null;
    }

    private static function withCode(string $text): string
    {
        return (string) preg_replace('/`([^`]+)`/', '<code>$1</code>', Html::encode($text));
    }
}
