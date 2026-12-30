<?php

/**
 * PHPMailer - PHP email transport unit tests.
 * PHP version 5.5.
 *
 * @author    Marcus Bointon <phpmailer@synchromedia.co.uk>
 * @copyright 2012 - 2020 Marcus Bointon
 * @license   https://www.gnu.org/licenses/old-licenses/lgpl-2.1.html GNU Lesser General Public License
 */

namespace PHPMailer\Test\PHPMailer;

use PHPMailer\Test\PreSendTestCase;

/**
 * Test using a callable to resolve images in msgHTML().
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::msgHTML
 */
final class MsgHTMLImageResolverTest extends PreSendTestCase
{
    public function testOnlyExactImageAttributesAreResolved()
    {
        $other = ' data-src="logo.gif" my-src="logo.gif" lowsrc="logo.gif" src2="logo.gif" src=logo.gif';
        $urls = [];
        $html = $this->Mail->msgHTML(
            '<img src="logo.gif"' . $other . "><img\nSRC = 'logo.gif'>",
            static function ($url) use (&$urls) {
                $urls[] = $url;

                return ['data' => 'GIF89a'];
            }
        );

        self::assertSame(['logo.gif', 'logo.gif'], $urls);
        $cid = $this->Mail->getAttachments()[0][7];
        self::assertSame(
            '<img src="cid:' . $cid . '"' . $other . '><img' . $this->Mail->getLE() . 'SRC="cid:' . $cid . '">',
            $html
        );
    }

    public function testOnlyExactBackgroundAttributesAreRemapped()
    {
        $url = 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';
        $other = ' x-background="' . $url . '" background2="' . $url . '"';
        $html = $this->Mail->msgHTML(
            '<table background="' . $url . '"' . $other . "><tr\tBACKGROUND = \"" . $url . '"></tr></table>'
        );

        $cid = $this->Mail->getAttachments()[0][7];
        self::assertSame(
            '<table background="cid:' . $cid . '"' . $other . "><tr\t" . 'BACKGROUND="cid:' . $cid . '"></tr></table>',
            $html
        );
    }

    /**
     * Images returned by the resolver are embedded; others are left untouched.
     */
    public function testImageResolver()
    {
        $urls = [];
        $this->Mail->msgHTML(
            '<img src="images/logo.gif"><img src="missing.png"><img src="https://example.com/a.png">'
                . '<img src="../secret.png">',
            static function ($url) use (&$urls) {
                $urls[] = $url;
                if ($url === 'images/logo.gif') {
                    return ['data' => 'GIF89a'];
                }

                return null;
            }
        );

        self::assertSame(['images/logo.gif', 'missing.png'], $urls, 'Only relative URLs are passed to the resolver');
        self::assertStringNotContainsString('src="images/logo.gif"', $this->Mail->Body);
        self::assertStringContainsString('src="missing.png"', $this->Mail->Body);
        self::assertStringContainsString('src="https://example.com/a.png"', $this->Mail->Body);
        self::assertStringContainsString('src="../secret.png"', $this->Mail->Body);

        self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
        $message = $this->Mail->getSentMIMEMessage();
        self::assertStringContainsString('Content-Type: image/gif; name=logo.gif', $message);
    }

    /**
     * Protocol-relative URLs (//host/path) are left untouched by msgHTML().
     */
    public function testProtocolRelativeUrlIsIgnored()
    {
        $urls = [];
        $html = '<img src="//cdn.example.com/a.png"><img src="https://example.com/b.png"><img src="images/c.png">';
        $this->Mail->msgHTML(
            $html,
            static function ($url) use (&$urls) {
                $urls[] = $url;

                return null;
            }
        );

        self::assertSame(['images/c.png'], $urls);
        self::assertStringContainsString('src="//cdn.example.com/a.png"', $this->Mail->Body);
        self::assertStringContainsString('src="https://example.com/b.png"', $this->Mail->Body);
        self::assertStringContainsString('src="images/c.png"', $this->Mail->Body);

        $this->Mail->msgHTML('<img src="//cdn.example.com/a.png">', __DIR__);
        self::assertStringContainsString('src="//cdn.example.com/a.png"', $this->Mail->Body);
    }

    /**
     * The directory separator must be kept even for a single-letter directory.
     */
    public function testSingleLetterImageDirectory()
    {
        $base = sys_get_temp_dir() . '/phpmailer-' . uniqid();
        $path = $base . '/i/logo.png';
        self::assertTrue(mkdir($base . '/i', 0700, true));
        try {
            copy(__DIR__ . '/../../examples/images/phpmailer_mini.png', $path);
            $this->Mail->msgHTML('<img src="i/logo.png">', $base);

            self::assertStringContainsString('src="cid:', $this->Mail->Body);
            self::assertSame($path, $this->Mail->getAttachments()[0][0]);
            self::assertTrue($this->Mail->preSend(), $this->Mail->ErrorInfo);
            $message = $this->Mail->getSentMIMEMessage();
            self::assertStringContainsString('Content-Type: image/png; name=logo.png', $message);
        } finally {
            unlink($path);
            rmdir($base . '/i');
            rmdir($base);
        }
    }

    /**
     * A string that happens to be the name of a function is still treated as a directory.
     */
    public function testFunctionNameIsNotACallable()
    {
        $this->Mail->msgHTML('<img src="composer.json">', 'strtoupper');
        self::assertStringContainsString('src="composer.json"', $this->Mail->Body);
    }
}
