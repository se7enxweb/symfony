<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\Component\HttpKernel\HttpCache;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Abstract class implementing Surrogate capabilities to Request and Response instances.
 *
 * @author Fabien Potencier <fabien@symfony.com>
 * @author Robin Chalas <robin.chalas@gmail.com>
 */
abstract class AbstractSurrogate implements SurrogateInterface
{
    protected $contentTypes;
    protected $phpEscapeMap = [
        ['<?', '<%', '<s', '<S'],
        ['<?php echo "<?"; ?>', '<?php echo "<%"; ?>', '<?php echo "<s"; ?>', '<?php echo "<S"; ?>'],
    ];

    /**
     * The maximum depth of nested includes, the default of Akamai.
     */
    private static $maxDepth = 15;

    private $depth = 0;

    /**
     * @param array $contentTypes An array of content-type that should be parsed for Surrogate information
     *                            (default: text/html, text/xml, application/xhtml+xml, and application/xml)
     */
    public function __construct(array $contentTypes = ['text/html', 'text/xml', 'application/xhtml+xml', 'application/xml'])
    {
        $this->contentTypes = $contentTypes;
    }

    /**
     * Returns a new cache strategy instance.
     *
     * @return ResponseCacheStrategyInterface A ResponseCacheStrategyInterface instance
     */
    public function createCacheStrategy()
    {
        return new ResponseCacheStrategy();
    }

    /**
     * {@inheritdoc}
     */
    public function hasSurrogateCapability(Request $request)
    {
        if (null === $value = $request->headers->get('Surrogate-Capability')) {
            return false;
        }

        return false !== strpos($value, sprintf('%s/1.0', strtoupper($this->getName())));
    }

    /**
     * {@inheritdoc}
     */
    public function addSurrogateCapability(Request $request)
    {
        $current = $request->headers->get('Surrogate-Capability');
        $new = sprintf('symfony="%s/1.0"', strtoupper($this->getName()));

        $request->headers->set('Surrogate-Capability', $current ? $current.', '.$new : $new);
    }

    /**
     * {@inheritdoc}
     */
    public function needsParsing(Response $response)
    {
        if (!$control = $response->headers->get('Surrogate-Control')) {
            return false;
        }

        $pattern = sprintf('#content="[^"]*%s/1.0[^"]*"#', strtoupper($this->getName()));

        return (bool) preg_match($pattern, $control);
    }

    /**
     * {@inheritdoc}
     */
    public function handle(HttpCache $cache, $uri, $alt, $ignoreErrors)
    {
        $subRequest = Request::create($uri, Request::METHOD_GET, [], $cache->getRequest()->cookies->all(), [], $cache->getRequest()->server->all());

        try {
            if (self::$maxDepth <= $this->depth) {
                throw new \RuntimeException(sprintf('Error when rendering "%s" (Maximum include depth of %d reached).', $subRequest->getUri(), self::$maxDepth));
            }

            ++$this->depth;

            try {
                $response = $cache->handle($subRequest, HttpKernelInterface::SUB_REQUEST, true);
            } finally {
                --$this->depth;
            }

            if (!$response->isSuccessful() && Response::HTTP_NOT_MODIFIED !== $response->getStatusCode()) {
                throw new \RuntimeException(sprintf('Error when rendering "%s" (Status code is %d).', $subRequest->getUri(), $response->getStatusCode()));
            }

            return $response->getContent();
        } catch (\Exception $e) {
            if ($alt) {
                return $this->handle($cache, $alt, '', $ignoreErrors);
            }

            if (!$ignoreErrors) {
                throw $e;
            }
        }

        return '';
    }

    /**
     * Remove the Surrogate from the Surrogate-Control header.
     */
    protected function removeFromControl(Response $response)
    {
        if (!$response->headers->has('Surrogate-Control')) {
            return;
        }

        $value = $response->headers->get('Surrogate-Control');
        $upperName = strtoupper($this->getName());

        if (sprintf('content="%s/1.0"', $upperName) == $value) {
            $response->headers->remove('Surrogate-Control');
        } elseif (preg_match(sprintf('#,\s*content="%s/1.0"#', $upperName), $value)) {
            $response->headers->set('Surrogate-Control', preg_replace(sprintf('#,\s*content="%s/1.0"#', $upperName), '', $value));
        } elseif (preg_match(sprintf('#content="%s/1.0",\s*#', $upperName), $value)) {
            $response->headers->set('Surrogate-Control', preg_replace(sprintf('#content="%s/1.0",\s*#', $upperName), '', $value));
        }
    }

    /**
     * Replaces CDATA sections, and comments when $maskComments is true, by placeholders so that the tags they contain are not processed.
     *
     * As in Varnish, "<!--esi" comments are not masked, and an unclosed CDATA section or comment runs until the end of the content.
     * The placeholders contain line breaks so that no tag can span over them, and none of the characters escaped by $phpEscapeMap.
     *
     * @param string $content
     * @param bool   $maskComments
     *
     * @return array The masked content and the masked sections indexed by their placeholder
     */
    protected static function maskCdataSections($content, $maskComments = false)
    {
        $sections = [];
        $masked = '';
        $offset = 0;
        $prefix = "\n".bin2hex(random_bytes(16))."\n";
        $pattern = $maskComments ? '/<!\[CDATA\[|<!--(?!esi)/' : '/<!\[CDATA\[/';

        while (preg_match($pattern, $content, $m, \PREG_OFFSET_CAPTURE, $offset)) {
            list($open, $start) = $m[0];
            $end = strpos($content, '<!--' === $open ? '-->' : ']]>', $start + \strlen($open));
            $end = false === $end ? \strlen($content) : $end + 3;
            $placeholder = $prefix.\count($sections).';';
            $sections[$placeholder] = (string) substr($content, $start, $end - $start);
            $masked .= substr($content, $offset, $start - $offset).$placeholder;
            $offset = $end;
        }

        return [$masked.substr($content, $offset), $sections];
    }

    /**
     * Puts back the sections masked by maskCdataSections(), escaping their PHP tags as the rest of the content.
     *
     * @param string $content
     *
     * @return string
     */
    protected function unmaskCdataSections($content, array $sections)
    {
        if (!$sections) {
            return $content;
        }

        foreach ($sections as $placeholder => $section) {
            $sections[$placeholder] = str_replace($this->phpEscapeMap[0], $this->phpEscapeMap[1], $section);
        }

        return strtr($content, $sections);
    }
}
