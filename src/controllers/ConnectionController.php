<?php

namespace AgilePixel\CraftAllsWell\controllers;

use AgilePixel\AllsWell\Connect\AuthorizationRequest;
use AgilePixel\AllsWell\Result;
use AgilePixel\CraftAllsWell\core\PendingConnect;
use AgilePixel\CraftAllsWell\craft\Wiring;
use AgilePixel\CraftAllsWell\utilities\AllsWellUtility;
use Craft;
use craft\helpers\UrlHelper;
use craft\web\Controller;
use craft\web\View;
use Throwable;
use yii\web\Response;

/**
 * The screen's buttons. Administrators only, whether or not admin changes are
 * allowed: the connection is not part of project config.
 */
final class ConnectionController extends Controller
{
    /**
     * The route All's Well sends the browser back to. Not under the plugin's
     * own name, which Craft keeps from anyone who isn't signed in.
     */
    public const RETURN_ROUTE = 'alls-well-connect';

    /**
     * The flash that says on the screen what came of a button, where that isn't plain to see.
     */
    public const OUTCOME = 'alls-well.outcome';

    /**
     * Craft's logs hold the session, without what is called a secret.
     */
    private const PENDING = 'alls-well.connect-secret';

    private const EXPIRED = 'That connection request expired or was replaced by a newer one. Click Connect again.';

    /**
     * The way back checks who is there itself.
     *
     * @var array<string, int>|bool|int
     */
    protected array|bool|int $allowAnonymous = ['return' => self::ALLOW_ANONYMOUS_LIVE | self::ALLOW_ANONYMOUS_OFFLINE];

    public static function returnUrl(): string
    {
        return UrlHelper::cpUrl(self::RETURN_ROUTE);
    }

    /**
     * Remember the request in this person's session, and send their browser to All's Well.
     */
    public function actionStart(): Response
    {
        $this->requireChange();

        $wiring = new Wiring;
        $view = $wiring->statusView(self::returnUrl());
        $problem = $view->buttonProblem ?? $wiring->runner()->connectProblem();
        if ($problem !== null) {
            return $this->failed($problem);
        }

        try {
            $request = $wiring->runner()->authorizationRequest(self::returnUrl());
            Craft::$app->getSession()->set(self::PENDING, PendingConnect::keep($request, (int) Craft::$app->getUser()->getId()));
        } catch (Throwable) {
            return $this->failed('This site could not start connecting. Try again.');
        }

        return $this->redirect($request->url($this->request->getBodyParam('signup') === '1'));
    }

    /**
     * The way back from All's Well. With Strict cookies the browser brings
     * none here, so a page goes on to the same address, which brings them.
     */
    public function actionReturn(): Response
    {
        $this->requireCpRequest();
        $this->response->getHeaders()->set('Referrer-Policy', 'no-referrer');

        if (Craft::$app->getUser()->getIsGuest() && $this->query('continued') === null) {
            return $this->renderTemplate('alls-well/_continue.twig', ['url' => $this->continueUrl()], View::TEMPLATE_MODE_CP);
        }

        $this->requireAdmin(false);

        $session = Craft::$app->getSession();
        $request = PendingConnect::of($session->get(self::PENDING), Craft::$app->getUser()->getId());
        // A forged return has no matching state, so it leaves the real request in place.
        if ($request === null || ! $request->matches($this->query('state'))) {
            return $this->failed(self::EXPIRED);
        }
        $session->remove(self::PENDING);

        return match ($this->query('error')) {
            null => $this->traded($request),
            'access_denied' => $this->noted('Connecting was cancelled, so nothing changed.'),
            default => $this->failed("All's Well could not connect this site. Click Connect again."),
        };
    }

    /**
     * Connect with a site token or enrolment key someone typed. Craft's logs
     * hold what was posted too, without what is called a token.
     */
    public function actionCredential(): Response
    {
        $this->requireChange();
        $credential = $this->request->getBodyParam('token');

        return $this->said((new Wiring)->runner()->connectWithCredential(is_string($credential) ? $credential : ''), 'Connected.');
    }

    /**
     * Connect with the key that is set, or turn reporting back on.
     */
    public function actionResume(): Response
    {
        $this->requireChange();

        return $this->said((new Wiring)->runner()->connect(), 'Connected.');
    }

    public function actionReport(): Response
    {
        $this->requireChange();

        return $this->said((new Wiring)->runner()->report(manual: true), 'Report sent.');
    }

    public function actionDisconnect(): Response
    {
        $this->requireChange();

        return $this->said((new Wiring)->runner()->disconnect(), 'Disconnected.');
    }

    private function requireChange(): void
    {
        $this->requirePostRequest();
        $this->requireCpRequest();
        $this->requireAdmin(false);
    }

    private function traded(AuthorizationRequest $request): Response
    {
        return $this->said((new Wiring)->runner()->connectWithCode($request, $this->query('state'), $this->query('code')), 'Connected.');
    }

    /**
     * @param  string  $done  What to say when it went as it should.
     */
    private function said(Result $result, string $done): Response
    {
        return match ($result->outcome()) {
            Result::SENT => $this->done($done),
            Result::CONNECTED, Result::SKIPPED => $this->noted($result->message()),
            Result::PAUSED => $this->paused(),
            default => $this->failed($result->message()),
        };
    }

    private function done(string $what): Response
    {
        $this->setSuccessFlash($what);

        return $this->redirect(AllsWellUtility::url());
    }

    private function noted(string $what): Response
    {
        Craft::$app->getSession()->setNotice($what);

        return $this->shown($what, false);
    }

    /**
     * The screen says why, and what to do.
     */
    private function paused(): Response
    {
        $this->setFailFlash('Reporting is paused.');

        return $this->redirect(AllsWellUtility::url());
    }

    private function failed(string $why): Response
    {
        $this->setFailFlash($why);

        return $this->shown($why, true);
    }

    /**
     * Craft's own notice goes after a while, so the screen says it too.
     */
    private function shown(string $text, bool $isFailure): Response
    {
        Craft::$app->getSession()->setFlash(self::OUTCOME, ['text' => $text, 'isFailure' => $isFailure]);

        return $this->redirect(AllsWellUtility::url());
    }

    private function query(string $name): ?string
    {
        $value = $this->request->getQueryParam($name);

        return is_string($value) ? $value : null;
    }

    /**
     * This address once more, with what All's Well put in it and no more.
     */
    private function continueUrl(): string
    {
        $kept = [];
        foreach (['state', 'code', 'error'] as $name) {
            $value = $this->query($name);
            if ($value !== null && preg_match('/^[A-Za-z0-9._~-]{1,128}$/D', $value) === 1) {
                $kept[$name] = $value;
            }
        }

        return UrlHelper::cpUrl(self::RETURN_ROUTE, $kept + ['continued' => '1']);
    }
}
