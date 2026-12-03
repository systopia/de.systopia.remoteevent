<?php
/*-------------------------------------------------------+
| SYSTOPIA Remote Event Extension                        |
| Copyright (C) 2020 SYSTOPIA                            |
| Author: B. Endres (endres@systopia.de)                 |
+--------------------------------------------------------+
| This program is released as free software under the    |
| Affero GPL license. You can redistribute it and/or     |
| modify it under the terms of this license which you    |
| can read by viewing the included agpl.txt or online    |
| at www.gnu.org/licenses/agpl.html. Removal of this     |
| copyright header is strictly prohibited without        |
| written permission from the original author(s).        |
+--------------------------------------------------------*/

declare(strict_types = 1);

namespace Civi\RemoteParticipant\Event;

use Civi\RemoteEvent;
use Civi\RemoteParticipant\Event\Util\PriceFieldUtil;
use Civi\RemoteParticipant\RegistrationEventFactory;
use CRM_Remoteevent_RegistrationProfile;

/**
 * Class ValidateEvent
 *
 * @package Civi\RemoteParticipant\Event
 *
 * This event will be triggered at the beginning of the
 *  RemoteParticipant.validate API call, so the search parameters can be manipulated
 */
class ValidateEvent extends RemoteEvent {

  public const NAME = 'civi.remoteevent.registration.validate';

  /**
   * @var array<string, mixed> holds the original RemoteParticipant.validate submission */
  protected $submission;

  public function __construct($submission_data, $error_list = []) {
    $this->submission = $submission_data;
    $this->error_list = $error_list;
    $this->token_usages = ['invite', 'update'];
  }

  /**
   * {@inheritDoc}
   */
  public function getQueryParameters(): array {
    return $this->submission;
  }

  /**
   * @phpstan-return array<string, mixed>
   */
  public function getSubmission(): array {
    return $this->submission;
  }

  /**
   * Add an error to the given field
   *
   * @param string $fieldName
   *   field name
   *
   * @param string $errorMessage
   *   error message to be displayed to the user
   */
  public function addValidationError($fieldName, $errorMessage): void {
    // just pass to the underlying error system
    $this->addError($errorMessage, $fieldName);
  }

  /**
   * @phpstan-return list<array{string, string}>
   *   $validation error list (reference!)
   */
  public function &modifyValidationErrors() {
    return $this->error_list;
  }

  public function getAdditionalParticipantsCount(): int {
    $additionalKeys = preg_grep('#^additional_([0-9]+)(_|$)#', array_keys($this->getSubmission()));

    return array_reduce(
      FALSE === $additionalKeys ? [] : $additionalKeys,
      function(int $carry, string $item) {
        $currentCount = (int) preg_filter('#^additional_([0-9]+)(.*?)$#', '$1', $item);
        return max($carry, $currentCount);
      },
      0
    );
  }

  public function getRequestedParticipantCount(int $additionalParticipantsCount): int {
    $event = $this->getEvent();
    if (NULL === $event) {
      return 0;
    }
    $submission = $this->getSubmission();
    $priceFields = PriceFieldUtil::getPriceFields($event);
    $maxRequestedParticipantCounts = [];
    foreach (CRM_Remoteevent_RegistrationProfile::getPriceFieldsToValidate(
      $priceFields,
      $additionalParticipantsCount
    ) as $fieldName => $priceFieldId) {
      /** @var int $participantNo 0 for the initial participant, 1-N for additional participants */
      $participantNo = RegistrationEventFactory::getAdditionalParticipantNo($fieldName) ?? 0;
      $priceField = $priceFields[$priceFieldId];
      $priceFieldValues = PriceFieldUtil::getPriceFieldValues($priceField['price_field.id']);
      $priceFieldValueId = $priceField['price_field.is_enter_qty']
        ? array_key_first($priceFieldValues)
        : self::toNullableInt($submission[$fieldName] ?? NULL);
      if (NULL === $priceFieldValueId) {
        continue;
      }

      // For each participant (initial and additional), use the maximum count of participants in price fields to be used
      // for this registration.
      $maxRequestedParticipantCounts[$participantNo] = max(
        self::toNullableInt($priceFieldValues[$priceFieldValueId]['count'] ?? NULL) ?? 1,
        $maxRequestedParticipantCounts[$participantNo] ?? 0
      );
    }

    return array_sum($maxRequestedParticipantCounts);
  }

  private static function toNullableInt(mixed $value): ?int {
    return is_numeric($value) ? (int) $value : NULL;
  }

}
