<?php
// uddeIM - GNU/GPLv3, see LICENSES folder.

namespace Uddeim\Plugin\System\UddeimPush\Helper;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

/**
 * The key pair of this site. With it, the site proves to the push services who sends the notification (VAPID, RFC 8292).
 * It is made once. With another key, all browsers have to turn on the notifications again.
 */
final class Keys
{
    private ?object $pair = null;

    public function __construct(private DatabaseInterface $db)
    {
    }

    /** The public key for the browser. */
    public function getPublic(): string
    {
        return $this->getPair()->public_key;
    }

    /** The header "Authorization" for a push service. */
    public function getAuthorization(string $origin, string $site): string
    {
        $pair   = $this->getPair();
        $header = self::encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::encode(json_encode(['aud' => $origin, 'exp' => time() + 12 * 3600, 'sub' => $site], JSON_UNESCAPED_SLASHES));

        if (!openssl_sign($header . '.' . $claims, $signature, $pair->private_key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Cannot sign for the push service: ' . openssl_error_string());
        }

        return 'vapid t=' . $header . '.' . $claims . '.' . self::encode(self::toRaw($signature)) . ', k=' . $pair->public_key;
    }

    private function getPair(): object
    {
        if (!$this->pair) {
            $this->pair = $this->load();
        }

        if (!$this->pair) {
            $this->create();
            $this->pair = $this->load() ?? throw new \RuntimeException('Cannot store the key for push notifications');
        }

        return $this->pair;
    }

    private function load(): ?object
    {
        $query = $this->db->getQuery(true)->select($this->db->quoteName(['private_key', 'public_key']))
            ->from($this->db->quoteName('#__uddeim_push_key'))->where($this->db->quoteName('id') . ' = 1');

        return $this->db->setQuery($query)->loadObject() ?: null;
    }

    private function create(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);

        if (!$key || !openssl_pkey_export($key, $private)) {
            throw new \RuntimeException('Cannot make a key for push notifications: ' . openssl_error_string());
        }

        $point  = openssl_pkey_get_details($key)['ec'];
        $public = self::encode("\x04" . str_pad($point['x'], 32, "\0", STR_PAD_LEFT) . str_pad($point['y'], 32, "\0", STR_PAD_LEFT));

        // Two requests can come here at the same time. The first one wins.
        $this->db->setQuery('INSERT IGNORE INTO ' . $this->db->quoteName('#__uddeim_push_key') . ' (id, private_key, public_key) VALUES (1, '
            . $this->db->quote($private) . ', ' . $this->db->quote($public) . ')')->execute();
    }

    /** OpenSSL gives the two numbers of the signature in DER, the push services want them as 2 x 32 bytes. */
    private static function toRaw(string $der): string
    {
        $raw    = '';
        $offset = 2;

        for ($i = 0; $i < 2; $i++) {
            $length  = \ord($der[$offset + 1]);
            $raw    .= str_pad(ltrim(substr($der, $offset + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $raw;
    }

    private static function encode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
