<?php

namespace AgilePixel\CraftAllsWell\listeners;

use AgilePixel\AllsWell\Result;
use AgilePixel\CraftAllsWell\craft\Afterwards;
use AgilePixel\CraftAllsWell\craft\Hangup;
use AgilePixel\CraftAllsWell\craft\Wiring;
use Craft;
use craft\helpers\App;
use yii\base\Application;
use yii\base\Event;
use yii\web\Response;

/**
 * Sends a report that is due once a page has been handed over, so that a site
 * without cron reports too. Nobody waits for it.
 */
final class AfterVisits
{
    /**
     * How often, in seconds, visits look whether one is due.
     */
    private const EVERY = 60;

    /**
     * The most seconds a request to All's Well may keep a PHP process.
     */
    private const AT_MOST = 10;

    private function __construct() {}

    /**
     * Whether visits can send reports here. An ephemeral host stops PHP with the answer.
     */
    public static function arePossible(): bool
    {
        return Hangup::isPossible() && ! App::isEphemeral();
    }

    public static function listen(): void
    {
        if (self::arePossible()) {
            Event::on(Response::class, Response::EVENT_AFTER_SEND, function (Event $event): void {
                if (self::isPage($event->sender)) {
                    Afterwards::do('visit', self::report(...));
                }
            });
        }
    }

    /**
     * An answer sent in the ordinary way, and not by an error handler or by
     * code that has more to do once it's sent.
     */
    private static function isPage(mixed $response): bool
    {
        return $response === Craft::$app->getResponse()
            && Craft::$app->state === Application::STATE_SENDING_RESPONSE
            && ! Craft::$app->getRequest()->getIsAjax()
            && ! Craft::$app->getIsInMaintenanceMode()
            && ! Lifecycle::isLeaving();
    }

    /**
     * Not add(), which Craft's database cache refuses for a key that expired
     * until it happens to collect it. Two visits that both look are no harm.
     */
    private static function isTimeToLook(string $place): bool
    {
        $cache = Craft::$app->getCache();
        $key = 'alls-well.visit.'.$place;
        if ($cache->get($key) !== false) {
            return false;
        }
        $cache->set($key, 1, self::EVERY);

        return true;
    }

    private static function report(): void
    {
        $wiring = new Wiring;
        // A page that left a transaction open would take the report's own records with it.
        if (! $wiring->visitsAreOn() || Craft::$app->getDb()->getTransaction() !== null || ! self::isTimeToLook($wiring->place)) {
            return;
        }

        Hangup::now();

        $runner = $wiring->runner(self::AT_MOST);
        $status = $runner->status();
        if ($status['next_report_at'] === null) {
            return;
        }

        $wiring->table->sawWeb(PHP_VERSION, true);
        if ($wiring->visits()->areDue($status) && $runner->report()->outcome() === Result::SENT) {
            $wiring->table->stampWeb();
        }
    }
}
