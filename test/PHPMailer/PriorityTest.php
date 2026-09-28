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

use PHPMailer\Test\TestCase;
use stdClass;

/**
 * Test Priority property and X-Priority header setting functionality.
 *
 * @covers \PHPMailer\PHPMailer\PHPMailer::createHeader
 * @covers \PHPMailer\PHPMailer\PHPMailer::sanitisePriority
 */
final class PriorityTest extends TestCase
{
    /**
     * Test priority header generation and property sanitisation.
     *
     * @dataProvider dataPriority
     *
     * @param mixed       $priority         Input priority value.
     * @param string|null $expectedHeader   Expected X-Priority header string or null if omitted.
     * @param int|null    $expectedPriority Expected sanitised Priority property value.
     */
    public function testPriority($priority, $expectedHeader, $expectedPriority)
    {
        $this->Mail->Priority = $priority;
        $headers = $this->Mail->createHeader();

        if ($expectedHeader !== null) {
            self::assertStringContainsString($expectedHeader, $headers);
        } else {
            self::assertStringNotContainsString('X-Priority', $headers);
        }

        self::assertSame($expectedPriority, $this->Mail->Priority);
    }

    /**
     * Data provider.
     *
     * @return array
     */
    public static function dataPriority()
    {
        return [
            'default null' => [
                'priority'         => null,
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'valid: 1 (highest)' => [
                'priority'         => 1,
                'expectedHeader'   => 'X-Priority: 1',
                'expectedPriority' => 1,
            ],
            'valid: 2 (high)' => [
                'priority'         => 2,
                'expectedHeader'   => 'X-Priority: 2',
                'expectedPriority' => 2,
            ],
            'valid: 3 (normal)' => [
                'priority'         => 3,
                'expectedHeader'   => 'X-Priority: 3',
                'expectedPriority' => 3,
            ],
            'valid: 4 (low)' => [
                'priority'         => 4,
                'expectedHeader'   => 'X-Priority: 4',
                'expectedPriority' => 4,
            ],
            'valid: 5 (lowest)' => [
                'priority'         => 5,
                'expectedHeader'   => 'X-Priority: 5',
                'expectedPriority' => 5,
            ],
            'invalid: integer 0' => [
                'priority'         => 0,
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'invalid: negative integer' => [
                'priority'         => -1,
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'invalid: integer 6' => [
                'priority'         => 6,
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'invalid: large integer' => [
                'priority'         => 100,
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'invalid: numeric string 1' => [
                'priority'         => '1',
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'invalid: numeric string 3' => [
                'priority'         => '3',
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'invalid: text string' => [
                'priority'         => 'High',
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'invalid: empty string' => [
                'priority'         => '',
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'invalid: whitespace string' => [
                'priority'         => ' ',
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'invalid: header injection string' => [
                'priority'         => "1\r\nInjected-Header: evil",
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'invalid: float' => [
                'priority'         => 1.0,
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'invalid: boolean true' => [
                'priority'         => true,
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'invalid: boolean false' => [
                'priority'         => false,
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'invalid: array' => [
                'priority'         => [1],
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
            'invalid: object' => [
                'priority'         => new stdClass(),
                'expectedHeader'   => null,
                'expectedPriority' => null,
            ],
        ];
    }
}
