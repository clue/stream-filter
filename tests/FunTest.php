<?php

namespace Clue\Tests\StreamFilter;

use Clue\StreamFilter as Filter;
use PHPUnit\Framework\TestCase;

class FunTest extends TestCase
{
    public function testFunInRot13()
    {
        $rot = Filter\fun('string.rot13');

        $this->assertEquals('grfg', $rot('test'));
        $this->assertEquals('test', $rot($rot('test')));
        $this->assertEquals(null, $rot());
    }

    public function testFunInQuotedPrintable()
    {
        $encode = Filter\fun('convert.quoted-printable-encode');
        $decode = Filter\fun('convert.quoted-printable-decode');

        $this->assertEquals('t=C3=A4st', $encode('täst'));
        $this->assertEquals('täst', $decode($encode('täst')));
        $this->assertEquals(null, $encode());
    }

    public function testFunWriteAfterCloseRot13()
    {
        $this->setExpectedException('RuntimeException');
        $rot = Filter\fun('string.rot13');

        $this->assertEquals(null, $rot());
        $rot('test');
    }

    public function testFunInvalidWithoutCallingCustomErrorHandler()
    {
        $this->setExpectedException('RuntimeException');

        $error = null;
        set_error_handler(function ($_, $errstr) use (&$error) {
            $error = $errstr;
        });

        try {
            Filter\fun('unknown');
        } catch (\RuntimeException $e) {
            restore_error_handler();
            $this->assertNull($error);
            throw $e;
        }
    }

    public function testFunRestoresErrorHandlerWhenFilterNameIsInvalidType()
    {
        if (PHP_VERSION < 8) $this->markTestSkipped('Only supported on PHP 8+ (PHP 8 throws TypeError automatically)');

        $handler = function () { };
        set_error_handler($handler);

        $error = null;
        try {
            Filter\fun(array());
        } catch (\TypeError $e) {
            $error = $e;
        }

        $current = set_error_handler('var_dump');
        restore_error_handler();
        restore_error_handler();

        $this->assertInstanceOf('TypeError', $error);
        $this->assertSame($handler, $current);
    }

    public function testFunRestoresErrorHandlerWhenFilterThrowsException()
    {
        $handler = function () { };
        set_error_handler($handler);

        $exception = null;
        try {
            Filter\fun(Filter\register(), 'a-b-c');
        } catch (\InvalidArgumentException $e) {
            $exception = $e;
        }

        $current = set_error_handler('var_dump');
        restore_error_handler();
        restore_error_handler();

        $this->assertInstanceOf('InvalidArgumentException', $exception);
        $this->assertSame($handler, $current);
    }

    public function testFunInBase64()
    {
        $encode = Filter\fun('convert.base64-encode');
        $decode = Filter\fun('convert.base64-decode');

        $string = 'test';
        $this->assertEquals(base64_encode($string), $encode($string) . $encode());
        $this->assertEquals($string, $decode(base64_encode($string)));

        $encode = Filter\fun('convert.base64-encode');
        $decode = Filter\fun('convert.base64-decode');
        $this->assertEquals($string, $decode($encode($string) . $encode()));

        $encode = Filter\fun('convert.base64-encode');
        $this->assertEquals(null, $encode());
    }

    public function setExpectedException($exception, $message = '', $code = 0)
    {
        if (method_exists($this, 'expectException')) {
            $this->expectException($exception);
            if ($message !== '') {
                $this->expectExceptionMessage($message);
            }
            $this->expectExceptionCode($code);
        } else {
            parent::setExpectedException($exception, $message, $code);
        }
    }

}
