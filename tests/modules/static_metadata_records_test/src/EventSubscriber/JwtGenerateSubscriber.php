<?php

namespace Drupal\static_metadata_records_test\EventSubscriber;

use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\State\StateInterface;
use Drupal\jwt\Authentication\Event\JwtAuthEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Records who a JWT is generated for, and can make the generation fail.
 */
class JwtGenerateSubscriber implements EventSubscriberInterface {

  /**
   * State key holding the uid of the user each JWT was generated as.
   */
  const UIDS = 'static_metadata_records_test.jwt_uids';

  /**
   * State key that, when set, makes the token generation throw it.
   */
  const FAIL = 'static_metadata_records_test.jwt_fail';

  /**
   * Constructs the subscriber.
   *
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service.
   */
  public function __construct(
    protected AccountProxyInterface $currentUser,
    protected StateInterface $state,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [JwtAuthEvents::GENERATE => ['onGenerate', 100]];
  }

  /**
   * Records the current user, then throws if a failure was requested.
   */
  public function onGenerate(): void {
    $uids = $this->state->get(self::UIDS, []);
    $uids[] = (int) $this->currentUser->id();
    $this->state->set(self::UIDS, $uids);

    $message = $this->state->get(self::FAIL);
    if ($message) {
      throw new \RuntimeException($message);
    }
  }

}
