<?php

/**
 * PHPMailer - PHP email transport unit tests.
 * PHP version 5.5.
 *
 * @author    Marcus Bointon <phpmailer@synchromedia.co.uk>
 * @author    Andy Prevost
 * @copyright 2012 - 2020 Marcus Bointon
 * @copyright 2004 - 2009 Andy Prevost
 * @license   https://www.gnu.org/licenses/old-licenses/lgpl-2.1.html GNU Lesser General Public License
 */

namespace PHPMailer\Test\PHPMailer;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\Test\TestCase;

/**
 * Test HTML to text conversion functionality.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::html2text
 * @covers \PHPMailer\PHPMailer\PHPMailer::convertFromUtf8
 * @covers \PHPMailer\PHPMailer\PHPMailer::mbstringSupportsCharset
 */
final class Html2TextTest extends TestCase
{
    /**
     * Test converting an arbitrary HTML string into plain text.
     *
     * @dataProvider dataHtml2Text
     *
     * @param string $input    Arbitrary string, potentially containing HTML.
     * @param string $expected The expected function return value.
     * @param string $charset  Optional. Charset to use.
     */
    public function testHtml2Text($input, $expected, $charset = null)
    {
        if (isset($charset)) {
            $this->Mail->CharSet = $charset;
        }

        $result = $this->Mail->html2text($input);
        self::assertSame($expected, $result);
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataHtml2Text()
    {
        return [
            'Plain text, no encoded entities, surrounded by whitespace' => [
                'input'    => '  Lorem ipsum dolor sit amet, consectetur adipiscing elit.  ',
                'expected' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit.',
            ],
            'Plain text with encoded entities' => [
                'input'    => 'I&ntilde;t&euml;rn&acirc;ti&ocirc;n&agrave;liz&aelig;ti&oslash;n',
                'expected' => 'Iñtërnâtiônàlizætiøn',
                'charset'  => PHPMailer::CHARSET_UTF8
            ],

            'Simple HTML, including HTML comment and encoded quotes' => [
                'input'    => '<p>Test paragraph.</p>'
                    . '<!-- Comment -->'
                    . ' <a href="#fragment">Other text with &#39; and &quot;</a>',
                'expected' => 'Test paragraph. Other text with \' and "',
            ],
            'Simple HTML, including self-closing tags' => [
                'input'    => '<p>Test<br/>paragraph<br /><img src="file.png" alt="alt text" />.</p>',
                'expected' => 'Testparagraph.',
            ],
            'Simple HTML, paragraph fusing' => [
                'input'    => '<div>
<P style="color:blue;">color is blue</P><p>size is <span style="font-size:200%;">huge</span></p>
<p>material is wood</p>
</div>',
                'expected' => 'color is bluesize is huge
material is wood',
            ],
            'Full HTML message with head, title, body etc' => [
                'input'    => <<<EOT
<html>
    <head>
        <title>HTML email test</title>
    </head>
    <body>
        <h1>PHPMailer does HTML!</h1>
        <p>This is a <strong>test message</strong> written in HTML.<br>
        Go to <a href="https://github.com/PHPMailer/PHPMailer">
        https://github.com/PHPMailer/PHPMailer</a>
        for new versions of PHPMailer.</p>
        <p>Thank you!</p>
    </body>
</html>
EOT
                ,
                // Note: be careful when updating & saving this file. The trailing space on
                // the line with "Go to " needs to be preserved!
                'expected' => <<<EOT
PHPMailer does HTML!
        This is a test message written in HTML.
        Go to 
        https://github.com/PHPMailer/PHPMailer
        for new versions of PHPMailer.
        Thank you!
EOT
                ,
            ],
            // PHP bug: https://bugs.php.net/bug.php?id=78346
            'Plain text, with PHP short open echo tags' => [
                'input'    => "<?= '<?= 1 ?>' ?>2",
                'expected' => '2',
            ],
            // Script and style tags in the body are invalid HTML; since the head section
            // is now dropped wholesale, their content is no longer stripped (see GHSA-8pm4-gwh7-hq8h).
            'HTML with script tag' => [
                'input'    => 'lorem<script>alert("xss")</script>ipsum',
                'expected' => 'loremalert("xss")ipsum',
            ],
            'HTML with style tag with content. uppercase HTML tags' => [
                'input'    => "lorem<STYLE>* { display: 'none' }</STYLE>ipsum",
                'expected' => "lorem* { display: 'none' }ipsum",
            ],
            'HTML with script tag nested in style tag' => [
                'input'    => "lorem<style>* { display: 'none' }<script>alert('xss')</script></style>ipsum",
                'expected' => "lorem* { display: 'none' }alert('xss')ipsum",
            ],

            'Plain text which will turn into HTML script tag on decoding' => [
                'input'    => 'lorem&lt;script&gt;alert("xss")&lt;/script&gt;ipsum',
                'expected' => 'lorem<script>alert("xss")</script>ipsum',
            ],
            'HTML with a "less than" sign in the text' => [
                'input'    => '<p><span style="color: #ff0000; background-color: #000000;">Complex</span> '
                    . '<span style="font-family: impact,chicago;">text <50% </span> '
                    . '<a href="https://example.com/"><em>with</em></a> '
                    . '<span style="font-size: 36pt;"><strong>tags</strong></span></p>',
                'expected' => 'Complex text',
            ],
            'HTML with an encoded "less than" sign in the text' => [
                'input'    => '<p><span style="color: #ff0000; background-color: #000000;">Complex</span> '
                    . '<span style="font-family: impact,chicago;">text &lt;50% </span> '
                    . '<a href="https://example.com/"><em>with</em></a> '
                    . '<span style="font-size: 36pt;"><strong>tags</strong></span></p>',
                'expected' => 'Complex text <50%  with tags',
            ],
        ];
    }

    /**
     * Test that entities are converted to a charset that `html_entity_decode()` does not know,
     * instead of being written as UTF-8 with a warning.
     *
     * @dataProvider dataHtml2TextCharsetUnknownToPHP
     *
     * @param string $input    Arbitrary string, potentially containing HTML.
     * @param string $expected The expected function return value.
     * @param string $charset  Charset to use.
     */
    public function testHtml2TextCharsetUnknownToPHP($input, $expected, $charset)
    {
        if (0 === strpos($charset, 'windows-') && !function_exists('iconv')) {
            self::markTestSkipped('mbstring does not know ' . $charset . ', so this needs iconv');
        }

        $this->Mail->CharSet = $charset;

        self::assertSame($expected, $this->Mail->html2text($input));
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataHtml2TextCharsetUnknownToPHP()
    {
        return [
            'windows-1250' => [
                'input'    => '<p>Za&#380;&oacute;&#322;&#263;&nbsp;&amp;&#x20;&#39;&lt;b&gt;&#39;</p>',
                'expected' => "Za\xBF\xF3\xB3\xE6\xA0& '<b>'",
                'charset'  => 'windows-1250',
            ],
            'windows-1256, text already in the message charset' => [
                'input'    => "<p>\xC7\xE1 &#1575;&#x644;&nbsp;&eacute;</p>",
                'expected' => "\xC7\xE1 \xC7\xE1\xA0\xE9",
                'charset'  => 'windows-1256',
            ],
            'iso-8859-2' => [
                'input'    => '<p>Za&#380;&oacute;&#322;&#263;&nbsp;!</p>',
                'expected' => "Za\xBF\xF3\xB3\xE6\xA0!",
                'charset'  => 'iso-8859-2',
            ],
            'Entities without a character in the charset, and things that are no entities' => [
                'input'    => 'A &ntilde; &#1575; &amp;eacute; &apos; &foo; &amp &',
                'expected' => 'A &ntilde; &#1575; &eacute; &apos; &foo; &amp &',
                'charset'  => 'iso-8859-2',
            ],
            'Charset without a non-breaking space' => [
                'input'    => 'a&nbsp;b &eacute;',
                'expected' => 'a b &eacute;',
                'charset'  => 'us-ascii',
            ],
            'UTF-8 spelled without the hyphen' => [
                'input'    => '&eacute;&#322;',
                'expected' => "\xC3\xA9\xC5\x82",
                'charset'  => 'UTF8',
            ],
        ];
    }

    /**
     * Test that the head section of an HTML document is dropped in its entirety,
     * irrespective of tag case, and that only the body content survives.
     *
     * @dataProvider dataHtml2TextHeadSection
     *
     * @param string $input    Arbitrary string, potentially containing HTML.
     * @param string $expected The expected function return value.
     */
    public function testHtml2TextHeadSection($input, $expected)
    {
        $result = $this->Mail->html2text($input);
        self::assertSame($expected, $result);
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataHtml2TextHeadSection()
    {
        return [
            'Lowercase </head>' => [
                'input'    => '<html><head><title>Title</title><script>alert(1)</script></head>'
                    . '<body><p>Body</p></body></html>',
                'expected' => 'Body',
            ],
            'Uppercase </HEAD>' => [
                'input'    => '<HTML><HEAD><TITLE>Title</TITLE></HEAD><BODY>B</BODY></HTML>',
                'expected' => 'B',
            ],
            'Mixed case </Head>' => [
                'input'    => '<head><title>Title</title></Head><p>Body</p>',
                'expected' => 'Body',
            ],
            'Style and script in head are dropped along with it' => [
                'input'    => '<head><style>p { color: red; }</style><script>alert(1)</script>'
                    . '<title>Title</title></head><p>Body</p>',
                'expected' => 'Body',
            ],
        ];
    }

    /**
     * Test that anything after the end of the body section is dropped,
     * irrespective of tag case, so trailing script tags are not included.
     *
     * @dataProvider dataHtml2TextBodyEnd
     *
     * @param string $input    Arbitrary string, potentially containing HTML.
     * @param string $expected The expected function return value.
     */
    public function testHtml2TextBodyEnd($input, $expected)
    {
        $result = $this->Mail->html2text($input);
        self::assertSame($expected, $result);
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataHtml2TextBodyEnd()
    {
        return [
            'Trailing script after </body> is dropped' => [
                'input'    => '<body>Visible text</body><script>alert(1)</script>',
                'expected' => 'Visible text',
            ],
            'Uppercase </BODY>' => [
                'input'    => '<body>Visible text</BODY><script>alert(1)</script>',
                'expected' => 'Visible text',
            ],
            'Text after </body> is dropped' => [
                'input'    => '<body>Visible text</body>Trailing junk',
                'expected' => 'Visible text',
            ],
            'No </body>, trailing script kept (invalid HTML)' => [
                'input'    => 'Visible text<script>alert(1)</script>',
                'expected' => 'Visible textalert(1)',
            ],
        ];
    }

    /**
     * Test that large inputs which would previously exhaust the PCRE backtrack limit
     * (causing preg_replace() to return null and this method to return an empty string,
     * and providing a quadratic-time DoS vector, see GHSA-8pm4-gwh7-hq8h) are now handled
     * in linear time, retaining their content.
     */
    public function testHtml2TextLargeUnbalancedInput()
    {
        $input = '<script>' . str_repeat('A', 1200000) . 'rest of body';

        $result = $this->Mail->html2text($input);

        self::assertSame(str_repeat('A', 1200000) . 'rest of body', $result);
    }

    /**
     * Test that a document with a head section generates the same text as the
     * equivalent document without the head section.
     */
    public function testHtml2TextHeadEquivalence()
    {
        $withHead = '<html><head><title>Title</title>'
            . "<style>body { font-family: sans-serif; }</style></head><body>\r\n"
            . '<p>Some body text</p></body></html>';
        $withoutHead = "\r\n<p>Some body text</p>";

        self::assertSame(
            $this->Mail->html2text($withoutHead),
            $this->Mail->html2text($withHead)
        );
    }

    /**
     * Test the use of the `$callback` parameter to use a custom callback function or fall back to the
     * native implementation.
     *
     * @dataProvider dataHtml2TextAdvanced
     *
     * @param string   $input    Arbitrary string, potentially containing HTML.
     * @param callable $callback A callback function to use.
     * @param string   $expected The expected function return value.
     */
    public function testHtml2TextAdvanced($input, $callback, $expected)
    {
        $result = $this->Mail->html2text($input, $callback);
        self::assertSame($expected, $result);
    }

    /**
     * Data provider.
     *
     * Note: the callbacks used here are inherently unsafe, but that's not the point
     * of the test. The point is to make sure that the function logic correctly chooses
     * the use of the native conversion versus a provided callback function, not to test
     * that the callback does the conversion correctly.
     *
     * @return array
     */
    public static function dataHtml2TextAdvanced()
    {
        $obj = new HasCallback();

        return [
            'No HTML, simple (unsafe) function name callback' => [
                'input'    => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit.',
                'callback' => 'strip_tags',
                'expected' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit.',
            ],
            'Has HTML, simple (unsafe) closure callback' => [
                'input'    => 'Lorem <div>ipsum</div> dolor sit amet<br/>,'
                    . ' consectetur <script>adipiscing()</script> elit.',
                'callback' => static function ($html) {
                    return strip_tags($html);
                },
                'expected' => 'Lorem ipsum dolor sit amet, consectetur adipiscing() elit.',
            ],
            'Has HTML, simple (unsafe) static class method callback' => [
                'input'    => 'Lorem <div>ipsum</div> dolor sit amet<br/>,'
                    . ' consectetur <script>adipiscing()</script> elit.',
                'callback' => [HasCallback::class, 'methodBasedCallback'],
                'expected' => 'Lorem ipsum dolor sit amet, consectetur adipiscing() elit.',
            ],
            'Has HTML, simple (unsafe) object method callback' => [
                'input'    => 'Lorem <div>ipsum</div> dolor sit amet<br/>,'
                    . ' consectetur <script>adipiscing()</script> elit.',
                'callback' => [$obj, 'methodBasedCallback'],
                'expected' => 'Lorem ipsum dolor sit amet, consectetur adipiscing() elit.',
            ],
            'Has HTML, explicitly use internal converter (callback = true)' => [
                'input'    => 'Lorem <div>ipsum</div> dolor sit amet<br/>,'
                    . ' consectetur <script>adipiscing()</script> elit.',
                'callback' => true,
                'expected' => 'Lorem ipsum dolor sit amet, consectetur adipiscing() elit.',
            ],
            'Has HTML, use internal converter due to passing invalid callback (function)' => [
                'input'    => 'Lorem <div>ipsum</div> dolor sit amet<br/>,'
                    . ' consectetur <script>adipiscing()</script> elit.',
                'callback' => 'functionwhichdoesnotexist',
                'expected' => 'Lorem ipsum dolor sit amet, consectetur adipiscing() elit.',
            ],
            'Has HTML, use internal converter due to passing invalid callback (static method)' => [
                'input'    => 'Lorem <div>ipsum</div> dolor sit amet<br/>,'
                    . ' consectetur <script>adipiscing()</script> elit.',
                'callback' => ['claswhichdoesnotexist', 'foo'],
                'expected' => 'Lorem ipsum dolor sit amet, consectetur adipiscing() elit.',
            ],
        ];
    }
}

final class HasCallback
{
    /**
     * Simplistic callback function.
     */
    public static function methodBasedCallback($html)
    {
        return strip_tags($html);
    }
}
