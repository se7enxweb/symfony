<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Component\HttpKernel;

/**
 * Signs URIs.
 *
 * @author Fabien Potencier <fabien@symfony.com>
 */
class UriSigner
{
    private $secret;
    private $parameter;

    /**
     * @param string $secret    A secret
     * @param string $parameter Query string parameter to use
     */
    public function __construct($secret, $parameter = '_hash')
    {
        $this->secret = $secret;
        $this->parameter = $parameter;
    }

    /**
     * Signs a URI.
     *
     * The given URI is signed by adding the query string parameter
     * which value depends on the URI and the secret.
     *
     * @param string $uri A URI to sign
     *
     * @return string The signed URI
     */
    public function sign($uri)
    {
        $url = parse_url($uri);
        if (isset($url['query'])) {
            parse_str($url['query'], $params);
        } else {
            $params = [];
        }

        $uri = $this->buildUrl($url, $params);
        $params[$this->parameter] = $this->computeHash($uri);

        return $this->buildUrl($url, $params);
    }

    /**
     * Checks that a URI contains the correct hash.
     *
     * @param string $uri A signed URI
     *
     * @return bool True if the URI is signed correctly, false otherwise
     */
    public function check($uri)
    {
        $url = parse_url($uri);
        if (isset($url['query'])) {
            parse_str($url['query'], $params);
        } else {
            $params = [];
        }

        if (empty($params[$this->parameter]) || !\is_string($hash = $params[$this->parameter])) {
            return false;
        }

        // parse_url() rewrites every control character to an underscore, while PHP keeps it when it
        // fills $_GET: such a URI is not the one the application reads, and sign() never returns one.
        // Check with parse_url() because its C locale can differ from PCRE's.
        $bytes = 'x'.str_replace('#', '', count_chars($uri, 3));
        if ($bytes !== parse_url('?'.$bytes, \PHP_URL_QUERY)) {
            return false;
        }

        // sign() only writes names as parse_str() returns them. A name that PHP rewrites (e.g. "user.id",
        // read as "user_id") would merge here with the signed parameter, while its value is the one the
        // application reads. This also rejects an alias of the hash parameter such as ".hash".
        if (array_keys($params) !== array_keys(self::parseQuery($url['query']))) {
            return false;
        }

        // sign() writes one pair per value. PHP ignores some pairs, lets a later pair replace an earlier one
        // and stops reading after max_input_vars pairs: none of those is hashed, while another reader of
        // the same query string can take them into account.
        $values = 0;
        array_walk_recursive($params, static function () use (&$values) { ++$values; });
        if ($values !== \count(preg_split('/['.preg_quote(ini_get('arg_separator.input'), '/').']/', $url['query'], -1, \PREG_SPLIT_NO_EMPTY))) {
            return false;
        }

        unset($params[$this->parameter]);

        return hash_equals($this->computeHash($this->buildUrl($url, $params)), $hash);
    }

    /**
     * Parses a query string like parse_str() does, but keeps the parameter names as they are spelled.
     *
     * parse_str() turns dots, spaces and unmatched brackets of parameter names into underscores.
     * This is HeaderUtils::parseQuery() of later Symfony versions, which the 3.4 line does not have.
     *
     * @param string $query
     *
     * @return array
     */
    private static function parseQuery($query)
    {
        $q = [];
        $glue = $separator = '&';

        if ('&' !== $separators = ini_get('arg_separator.input')) {
            // PHP splits a query string on every character of arg_separator.input
            $glue = $separator = $separators[0];
            $query = strtr($query, $separators, str_repeat($separator, \strlen($separators)));
        }

        foreach (explode($separator, $query) as $v) {
            $isEmpty = '' === $v;

            if (false !== $i = strpos($v, "\0")) {
                $v = substr($v, 0, $i);
            }

            if (false === $i = strpos($v, '=')) {
                $k = urldecode($v);
                $v = '';
            } else {
                $k = urldecode(substr($v, 0, $i));
                $v = substr($v, $i);
            }

            if (false !== $i = strpos($k, "\0")) {
                $k = substr($k, 0, $i);
            }

            $k = ltrim($k, ' ');

            if (false === $i = strpos($k, '[')) {
                // PHP counts a pair for max_input_vars even when it declares no parameter
                $q[] = '' === $k.$v && !$isEmpty ? '=' : bin2hex($k).$v;
            } else {
                $q[] = bin2hex(substr($k, 0, $i)).rawurlencode(substr($k, $i)).$v;
            }
        }

        parse_str(implode($glue, $q), $q);

        $query = [];

        foreach ($q as $k => $v) {
            if (false !== $i = strpos($k, '_')) {
                $query[substr_replace($k, hex2bin(substr($k, 0, $i)).'[', 0, 1 + $i)] = $v;
            } else {
                $query[hex2bin($k)] = $v;
            }
        }

        return $query;
    }

    private function computeHash($uri)
    {
        return base64_encode(hash_hmac('sha256', $uri, $this->secret, true));
    }

    private function buildUrl(array $url, array $params = [])
    {
        ksort($params, \SORT_STRING);
        $url['query'] = http_build_query($params, '', '&');

        $scheme = isset($url['scheme']) ? $url['scheme'].'://' : '';
        $host = isset($url['host']) ? $url['host'] : '';
        $port = isset($url['port']) ? ':'.$url['port'] : '';
        $user = isset($url['user']) ? $url['user'] : '';
        $pass = isset($url['pass']) ? ':'.$url['pass'] : '';
        $pass = ($user || $pass) ? "$pass@" : '';
        $path = isset($url['path']) ? $url['path'] : '';
        $query = isset($url['query']) && $url['query'] ? '?'.$url['query'] : '';
        $fragment = isset($url['fragment']) ? '#'.$url['fragment'] : '';

        return $scheme.$user.$pass.$host.$port.$path.$query.$fragment;
    }
}
