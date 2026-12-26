<?php

namespace App\Services\Articles;

use App\Models\Article;
use App\Models\MediaFile;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Support\Str;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Article text is HTML from the editor. clean() decides what may be stored, and
 * render() turns what is stored into what readers get.
 */
class ArticleHtml
{
    private const WORDS_PER_MINUTE = 200;

    /** @var array<string, array{0: string, 1: string}> Approved video sites: what an id looks like, and the player. */
    private const VIDEO = [
        'youtube' => ['[\w-]{11}', 'https://www.youtube-nocookie.com/embed/'],
        'vimeo' => ['\d{6,12}', 'https://player.vimeo.com/video/'],
    ];

    private const PICTURE = 'media/[a-z0-9]+/[\w-]+\.webp';

    private readonly HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)->withMaxInputLength(-1)
            ->allowLinkSchemes(['https', 'http', 'mailto', 'tel'])->allowRelativeLinks()->allowRelativeMedias();

        foreach (['p', 'h2', 'h3', 'h4', 'strong', 'em', 'u', 'ul', 'li', 'blockquote', 'hr', 'br', 'table', 'thead', 'tbody', 'tr', 'figcaption'] as $element) {
            $config = $config->allowElement($element);
        }

        $attributes = [
            'a' => ['href'], 'ol' => ['start'], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'], 'img' => ['src', 'alt'],
            'figure' => ['data-size', 'data-align'], 'div' => ['data-video'], 'sup' => ['data-ref'],
        ];

        foreach ($attributes as $element => $allowed) {
            $config = $config->allowElement($element, $allowed);
        }

        // Keep the words of anything else that holds text. Scripts and styles go with their contents.
        foreach (['h1', 'h5', 'h6', 'span', 'section', 'article', 'b', 'i', 's', 'code', 'pre', 'font'] as $element) {
            $config = $config->blockElement($element);
        }

        $this->sanitizer = new HtmlSanitizer($config);
    }

    /** Only the elements and addresses that the editor can make. Running it on its own result changes nothing. */
    public function clean(?string $html): string
    {
        if (blank($html)) {
            return '';
        }

        [$document, $body] = $this->parse($this->sanitizer->sanitize($html));

        foreach ($this->find($document, '//img') as $image) {
            if (preg_match('#^/storage/'.self::PICTURE.'$#D', $image->getAttribute('src')) !== 1) {
                $this->remove($this->holder($image));
            }
        }

        foreach ($this->find($document, '//div') as $div) {
            if ($this->player($div->getAttribute('data-video')) === null) {
                $this->unwrap($div);
            }
        }

        foreach ($this->find($document, '//figure') as $figure) {
            if ($figure->getElementsByTagName('img')->length !== 1) {
                $this->unwrap($figure);

                continue;
            }

            foreach (['data-size' => ['full', 'medium', 'small'], 'data-align' => ['center', 'left', 'right']] as $attribute => $choices) {
                if (! in_array($figure->getAttribute($attribute), $choices, true)) {
                    $figure->setAttribute($attribute, $choices[0]);
                }
            }
        }

        foreach ($this->find($document, '//sup') as $mark) {
            if (preg_match('/^[a-z0-9]{4,12}$/D', $mark->getAttribute('data-ref')) === 1) {
                $mark->textContent = '';
            } else {
                $this->unwrap($mark);
            }
        }

        return trim($this->write($document, $body));
    }

    /** @return array{html: string, contents: list<array{id: string, text: string}>} The text for readers, and its table of contents. */
    public function render(Article $article): array
    {
        if ($article->content === '') {
            return ['html' => '', 'contents' => []];
        }

        [$document, $body] = $this->parse($article->content);
        $contents = [];
        $used = [];

        foreach ($this->find($document, '//h2|//h3|//h4') as $heading) {
            $text = Str::squish($heading->textContent);
            $base = 'section-'.(Str::limit(Str::slug($text), 60, '') ?: 'part');
            $used[$base] = ($used[$base] ?? 0) + 1;
            $id = $used[$base] === 1 ? $base : "{$base}-{$used[$base]}";
            $heading->setAttribute('id', $id);

            if ($heading->nodeName === 'h2' && $text !== '') {
                $contents[] = ['id' => $id, 'text' => $text];
            }
        }

        $this->renderPictures($document);
        $this->renderCitations($document, $article);

        foreach ($this->find($document, '//div[@data-video]') as $div) {
            $frame = $document->createElement('iframe');
            $attributes = [
                'src' => (string) $this->player($div->getAttribute('data-video')), 'title' => 'Video', 'loading' => 'lazy',
                'allow' => 'fullscreen; picture-in-picture; encrypted-media', 'referrerpolicy' => 'strict-origin-when-cross-origin',
            ];

            foreach ($attributes as $name => $value) {
                $frame->setAttribute($name, $value);
            }

            $div->appendChild($frame);
        }

        foreach ($this->find($document, '//table') as $table) {
            // Wide tables scroll inside their own box.
            $box = $document->createElement('div');
            $box->setAttribute('data-table', '');
            $box->setAttribute('tabindex', '0');
            $table->parentNode?->replaceChild($box, $table);
            $box->appendChild($table);
        }

        foreach ($this->find($document, '//a[@href]') as $link) {
            $host = parse_url($link->getAttribute('href'), PHP_URL_HOST);

            if (is_string($host) && $host !== parse_url((string) config('app.url'), PHP_URL_HOST)) {
                $link->setAttribute('rel', 'nofollow noopener ugc');
            }
        }

        return ['html' => $this->write($document, $body), 'contents' => $contents];
    }

    /** @return list<string> Paths in the media library of the pictures in this text. */
    public static function pictures(string $html): array
    {
        preg_match_all('#/storage/('.self::PICTURE.')#', $html, $found);

        return array_values(array_unique($found[1]));
    }

    /** Takes one picture out of a text, with its caption. */
    public function withoutPicture(string $html, string $path): string
    {
        if (! str_contains($html, $path)) {
            return $html;
        }

        [$document, $body] = $this->parse($html);

        foreach ($this->find($document, '//img') as $image) {
            if ($image->getAttribute('src') === "/storage/{$path}") {
                $this->remove($this->holder($image));
            }
        }

        return $this->write($document, $body);
    }

    /** The words alone, for searching and counting. */
    public static function words(string $html): string
    {
        return Str::squish(html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5));
    }

    public static function count(string $words): int
    {
        return $words === '' ? 0 : count(explode(' ', $words));
    }

    public static function minutes(string $words): int
    {
        return max(1, (int) ceil(self::count($words) / self::WORDS_PER_MINUTE));
    }

    private function renderPictures(DOMDocument $document): void
    {
        $images = $this->find($document, '//img');
        $paths = array_map(fn (DOMElement $image) => Str::after($image->getAttribute('src'), '/storage/'), $images);
        $files = $paths === [] ? collect() : MediaFile::whereIn('path', $paths)->get()->keyBy('path');

        foreach ($images as $index => $image) {
            $image->setAttribute('loading', 'lazy');
            $image->setAttribute('decoding', 'async');
            $file = $files->get($paths[$index]);

            if ($file === null) {
                continue;
            }

            $image->setAttribute('width', (string) $file->width);
            $image->setAttribute('height', (string) $file->height);

            if ($file->srcset() !== null) {
                $image->setAttribute('srcset', $file->srcset());
                $image->setAttribute('sizes', '(min-width: 768px) 720px, 100vw');
            }

            $figure = $this->holder($image);

            if (filled($file->credit) && $figure->nodeName === 'figure') {
                $caption = $figure->getElementsByTagName('figcaption')->item(0) ?? $figure->appendChild($document->createElement('figcaption'));
                $caption->appendChild($document->createTextNode((trim($caption->textContent) === '' ? '' : ' ')."Credit: {$file->credit}"));
            }
        }
    }

    private function renderCitations(DOMDocument $document, Article $article): void
    {
        $numbers = [];

        foreach ($article->references as $reference) {
            $numbers[$reference->key] = count($numbers) + 1;
        }

        $seen = [];

        foreach ($this->find($document, '//sup') as $mark) {
            $key = $mark->getAttribute('data-ref');

            if (! isset($numbers[$key])) {
                $this->remove($mark);

                continue;
            }

            $number = $numbers[$key];
            $link = $document->createElement('a', "[{$number}]");
            $link->setAttribute('href', "#reference-{$number}");
            $link->setAttribute('aria-label', "Reference {$number}");

            // The way back from the bibliography leads to the first mention.
            if (! isset($seen[$key])) {
                $link->setAttribute('id', "cited-{$number}");
                $seen[$key] = true;
            }

            $mark->appendChild($link);
        }
    }

    private function player(string $video): ?string
    {
        [$site, $id] = [...explode(':', $video, 2), ''];
        [$pattern, $address] = self::VIDEO[$site] ?? [null, null];

        return $pattern !== null && preg_match("/^{$pattern}$/D", $id) === 1 ? $address.$id : null;
    }

    /** @return array{0: DOMDocument, 1: DOMElement} */
    private function parse(string $html): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        /** @var DOMElement $body */
        $body = $document->getElementsByTagName('body')->item(0);

        return [$document, $body];
    }

    /** @return list<DOMElement> A copy, so that elements can be removed while going through it. */
    private function find(DOMDocument $document, string $query): array
    {
        $found = (new DOMXPath($document))->query($query);

        return $found === false ? [] : array_values(array_filter(iterator_to_array($found), fn ($node) => $node instanceof DOMElement));
    }

    private function write(DOMDocument $document, DOMElement $body): string
    {
        return implode('', array_map(fn (DOMNode $node) => (string) $document->saveHTML($node), iterator_to_array($body->childNodes)));
    }

    /** A picture's figure, or the picture itself. */
    private function holder(DOMElement $image): DOMElement
    {
        for ($node = $image->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
            if ($node->nodeName === 'figure') {
                return $node;
            }
        }

        return $image;
    }

    private function remove(DOMNode $node): void
    {
        $node->parentNode?->removeChild($node);
    }

    private function unwrap(DOMElement $element): void
    {
        while ($element->firstChild !== null) {
            $element->parentNode?->insertBefore($element->firstChild, $element);
        }

        $this->remove($element);
    }
}
