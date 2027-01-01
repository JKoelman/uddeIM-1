<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.

namespace Uddeim\Plugin\System\UddeimPush\Helper;

defined('_JEXEC') or die;

use Composer\CaBundle\CaBundle;

/**
 * Sends the signal "there is a new message" to browsers (RFC 8030). It has no content, so the push services do not learn who
 * wrote a message or what is in it. The text of the notification is in the browser already, see worker.js.
 */
final class Sender
{
    /** Requests at the same time. */
    private const PARALLEL = 50;

    /** Seconds for all requests together. A message to very many users can take longer, then the last ones get no notification. */
    private const PATIENCE = 20;

    /** Seconds that the push service keeps the signal for a device that is off. */
    private const KEEP = 86400;

    /** The last answer of a push service: an HTTP status, 0 = no answer. */
    private int $status = 0;

    /** @param string $site address of the site, so that a push service can find the sender after a problem */
    public function __construct(private Keys $keys, private Devices $devices, private string $site)
    {
    }

    /**
     * @param object[] $devices id, endpoint
     * @param bool     $isTest  a test is not a message, so it is not kept
     *
     * @return int number of signals that the push services have accepted
     */
    public function send(array $devices, bool $isTest = false): int
    {
        $accepted = 0;
        $gone     = [];
        $answers  = [];
        $faults   = [];
        $end      = time() + self::PATIENCE;
        // One for all parts, so that the connections are used again.
        $multi    = curl_multi_init();

        foreach (array_chunk($devices, self::PARALLEL) as $part) {
            if (time() >= $end) {
                break;
            }

            foreach ($this->sendPart($multi, $part) as $id => $status) {
                $this->status        = $status;
                $answers[$status][] = $id;

                if ($status >= 200 && $status < 300) {
                    $accepted++;
                } elseif (\in_array($status, [404, 410], true)) {
                    // The user turned off the notifications in the browser, or the browser is gone.
                    $gone[] = $id;
                } else {
                    $faults[$status] = ($faults[$status] ?? 0) + 1;
                }
            }
        }

        curl_multi_close($multi);
        $this->devices->removeIds($gone);

        foreach ($isTest ? [] : $answers as $status => $ids) {
            $this->devices->note($ids, $status);
        }

        if ($faults) {
            $text = implode(', ', array_map(static fn ($status, $count) => "$count x " . ($status ?: 'no answer'), array_keys($faults), $faults));

            throw new \RuntimeException('A push service did not accept a notification: ' . $text);
        }

        return $accepted;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /** @return int[] HTTP status by device, 0 = no answer */
    private function sendPart(\CurlMultiHandle $multi, array $devices): array
    {
        $requests = [];

        foreach ($devices as $device) {
            $request = curl_init($device->endpoint);
            curl_setopt_array($request, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => '',
                CURLOPT_HTTPHEADER     => [
                    'Authorization: ' . $this->getAuthorization($device->endpoint),
                    'TTL: ' . self::KEEP,
                    // Otherwise a phone that is asleep gets the signal much later.
                    'Urgency: high',
                    // For a device that is off, a new signal takes the place of the one before.
                    'Topic: uddeim',
                    'Content-Type:',
                ],
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
                CURLOPT_PIPEWAIT       => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CAINFO         => CaBundle::getBundledCaBundlePath(),
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_WRITEFUNCTION  => static fn ($request, string $data): int => \strlen($data),
            ]);
            curl_multi_add_handle($multi, $request);
            $requests[$device->id] = $request;
        }

        do {
            $status = curl_multi_exec($multi, $running);

            if ($running) {
                curl_multi_select($multi, 0.5);
            }
        } while ($running && $status === CURLM_OK);

        $result = [];

        foreach ($requests as $id => $request) {
            $result[$id] = (int) curl_getinfo($request, CURLINFO_RESPONSE_CODE);
            curl_multi_remove_handle($multi, $request);
        }

        return $result;
    }

    private function getAuthorization(string $endpoint): string
    {
        static $known = [];
        $origin = 'https://' . parse_url($endpoint, PHP_URL_HOST);

        return $known[$origin] ??= $this->keys->getAuthorization($origin, $this->site);
    }
}
