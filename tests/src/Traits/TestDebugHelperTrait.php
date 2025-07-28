<?php

declare(strict_types=1);

namespace Drupal\Tests\custom_elements\Traits;

use Drupal\custom_elements\CustomElement;

/**
 * Provides debug helper methods for test classes.
 */
trait TestDebugHelperTrait {

  /**
   * Output debug information to a file.
   *
   * @param string $filename
   *   The filename to write to (typically in /tmp/).
   * @param mixed $data
   *   The data to output.
   * @param string $test_name
   *   (optional) The test name to include in the output.
   *   If not provided, will try to determine from backtrace.
   */
  protected function debug(string $filename, $data, string $test_name = ''): void {
    // Check if DEBUG_ENABLED constant is defined in the using class.
    // Default to FALSE if not defined.
    $debug_enabled = defined('self::DEBUG_ENABLED') ? self::DEBUG_ENABLED : FALSE;
    if (!$debug_enabled) {
      return;
    }

    // Handle CustomElement objects specially.
    if ($data instanceof CustomElement) {
      $data = $this->customElementToArray($data);
    }
    elseif (is_array($data)) {
      // Recursively convert any CustomElement objects in arrays.
      array_walk_recursive($data, function (&$value) {
        if ($value instanceof CustomElement) {
          $value = $this->customElementToArray($value);
        }
      });
    }

    // If we have the custom element normalizer service, use it.
    if ($this->container->has('custom_elements.normalizer')) {
      $serializer = $this->container->get('serializer');
      $serialize = function ($data) use ($serializer) {
        try {
          return json_decode($serializer->serialize($data, 'json'), TRUE);
        }
        catch (\Exception) {
          // Fallback to basic conversion if serialization fails.
          return $this->convertToSerializable($data);
        }
      };
    }
    else {
      // Fallback for when the service isn't available.
      $serialize = function ($data) {
        return $this->convertToSerializable($data);
      };
    }

    $debug_data = [
      'test' => $test_name ?: debug_backtrace()[1]['function'] ?? 'unknown',
      'timestamp' => date('Y-m-d H:i:s'),
      'data' => $serialize($data),
    ];

    file_put_contents($filename, json_encode($debug_data, JSON_PRETTY_PRINT));
  }

}
