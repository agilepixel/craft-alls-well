<?php

namespace AgilePixel\CraftAllsWell\utilities;

use AgilePixel\CraftAllsWell\Addon;
use AgilePixel\CraftAllsWell\controllers\ConnectionController;
use AgilePixel\CraftAllsWell\craft\Wiring;
use Craft;
use craft\base\Utility;
use craft\helpers\UrlHelper;
use craft\web\View;

/**
 * Utilities → All's Well: how the site reports, and the buttons that change it.
 */
final class AllsWellUtility extends Utility
{
    public static function displayName(): string
    {
        return "All's Well";
    }

    public static function id(): string
    {
        return Addon::HANDLE;
    }

    public static function icon(): string
    {
        return dirname(__DIR__).'/icon-mask.svg';
    }

    public static function url(): string
    {
        return UrlHelper::cpUrl('utilities/'.self::id());
    }

    public static function contentHtml(): string
    {
        $wiring = new Wiring;
        $wiring->sawWeb();
        $view = $wiring->statusView(ConnectionController::returnUrl());

        if (! Craft::$app->getUser()->getIsAdmin()) {
            $view = $view->forReaders();
        }

        return Craft::$app->getView()->renderTemplate('alls-well/_utility.twig', [
            'view' => $view,
            'outcome' => Craft::$app->getSession()->getFlash(ConnectionController::OUTCOME, null, true),
            'host' => $wiring->originHost(),
            'cronLine' => $view->step === null ? null : $wiring->cronLine(),
            'command' => $wiring->cronCommand(),
        ], View::TEMPLATE_MODE_CP);
    }
}
