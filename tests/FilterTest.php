<?php

namespace Clue\Tests\StreamFilter;

use Clue\StreamFilter;
use PHPUnit\Framework\TestCase;

class FilterTest extends TestCase
{
    public function testAppendSimpleCallback()
    {
        $stream = $this->createStream();

        StreamFilter\append($stream, function ($chunk) {
            return strtoupper($chunk);
        });

        fwrite($stream, 'hello');
        fwrite($stream, 'world');
        rewind($stream);

        $this->assertEquals('HELLOWORLD', stream_get_contents($stream));

        fclose($stream);
    }

    public function testAppendNativePhpFunction()
    {
        $stream = $this->createStream();

        StreamFilter\append($stream, 'strtoupper');

        fwrite($stream, 'hello');
        fwrite($stream, 'world');
        rewind($stream);

        $this->assertEquals('HELLOWORLD', stream_get_contents($stream));

        fclose($stream);
    }

    public static function provideCallables()
    {
        return array(
            'object method' => array(
                array(new CallableStub(), 'upper'),
                'HELLO'
            ),
            'object method with end event' => array(
                array(new CallableStub(), 'upperWithEnd'),
                'HELLO!'
            ),
            'static method array with end event' => array(
                array('Clue\Tests\StreamFilter\CallableStub', 'upperStaticWithEnd'),
                'HELLO!'
            ),
            'static method string with end event' => array(
                'Clue\Tests\StreamFilter\CallableStub::upperStaticWithEnd',
                'HELLO!'
            ),
            'invokable object with end event' => array(
                new CallableStub(),
                'HELLO!'
            )
        );
    }

    /**
     * @dataProvider provideCallables
     * @param callable $callback
     * @param string $expected
     */
    public function testAppendCallable($callback, $expected)
    {
        $stream = $this->createStream();

        $filter = StreamFilter\append($stream, $callback, STREAM_FILTER_WRITE);

        fwrite($stream, 'hello');
        StreamFilter\remove($filter);
        rewind($stream);

        $this->assertEquals($expected, stream_get_contents($stream));

        fclose($stream);
    }

    public function testAppendChangingChunkSize()
    {
        $stream = $this->createStream();

        StreamFilter\append($stream, function ($chunk) {
            return str_replace(array('a','e','i','o','u'), '', $chunk);
        });

        fwrite($stream, 'hello');
        fwrite($stream, 'world');
        rewind($stream);

        $this->assertEquals('hllwrld', stream_get_contents($stream));

        fclose($stream);
    }

    public function testAppendReturningEmptyStringWillNotPassThrough()
    {
        $stream = $this->createStream();

        StreamFilter\append($stream, function ($chunk) {
            return '';
        });

        fwrite($stream, 'hello');
        fwrite($stream, 'world');
        rewind($stream);

        $this->assertEquals('', stream_get_contents($stream));

        fclose($stream);
    }

    public function testAppendEndEventCanBeBufferedOnClose()
    {
        if (PHP_VERSION < 5.4) $this->markTestSkipped('Not supported on legacy PHP');

        $stream = $this->createStream();

        StreamFilter\append($stream, function ($chunk = null) {
            if ($chunk === null) {
                // this signals the end event
                return '!';
            }
            return $chunk . ' ';
        }, STREAM_FILTER_WRITE);

        $buffered = '';
        StreamFilter\append($stream, function ($chunk) use (&$buffered) {
            $buffered .= $chunk;
            return '';
        });

        fwrite($stream, 'hello');
        fwrite($stream, 'world');

        fclose($stream);

        $this->assertEquals('hello world !', $buffered);
    }

    public function testAppendEndEventWillBeCalledOnRemove()
    {
        $stream = $this->createStream();

        $ended = false;
        $filter = StreamFilter\append($stream, function ($chunk = null) use (&$ended) {
            if ($chunk === null) {
                $ended = true;
            }
            return $chunk;
        }, STREAM_FILTER_WRITE);

        $this->assertEquals(0, $ended);
        StreamFilter\remove($filter);
        $this->assertEquals(1, $ended);
    }

    public function testAppendEndEventWillBeCalledOnClose()
    {
        $stream = $this->createStream();

        $ended = false;
        StreamFilter\append($stream, function ($chunk = null) use (&$ended) {
            if ($chunk === null) {
                $ended = true;
            }
            return $chunk;
        }, STREAM_FILTER_WRITE);

        $this->assertEquals(0, $ended);
        fclose($stream);
        $this->assertEquals(1, $ended);
    }

    public function testAppendWriteOnly()
    {
        $stream = $this->createStream();

        $invoked = 0;

        StreamFilter\append($stream, function ($chunk) use (&$invoked) {
            ++$invoked;

            return $chunk;
        }, STREAM_FILTER_WRITE);

        fwrite($stream, 'a');
        fwrite($stream, 'b');
        fwrite($stream, 'c');
        rewind($stream);

        $this->assertEquals(3, $invoked);
        $this->assertEquals('abc', stream_get_contents($stream));

        fclose($stream);
    }

    public function testAppendReadOnly()
    {
        $stream = $this->createStream();

        $invoked = 0;

        StreamFilter\append($stream, function ($chunk) use (&$invoked) {
            ++$invoked;

            return $chunk;
        }, STREAM_FILTER_READ);

        fwrite($stream, 'a');
        fwrite($stream, 'b');
        fwrite($stream, 'c');
        rewind($stream);

        $this->assertEquals(0, $invoked);
        $this->assertEquals('abc', stream_get_contents($stream));
        $this->assertEquals(1, $invoked);

        fclose($stream);
    }

    public function testOrderCallingAppendAfterPrepend()
    {
        $stream = $this->createStream();

        StreamFilter\append($stream, function ($chunk) {
            return '[' . $chunk . ']';
        }, STREAM_FILTER_WRITE);

        StreamFilter\prepend($stream, function ($chunk) {
            return '(' . $chunk . ')';
        }, STREAM_FILTER_WRITE);

        fwrite($stream, 'hello');
        rewind($stream);

        $this->assertEquals('[(hello)]', stream_get_contents($stream));

        fclose($stream);
    }

    public function testRemoveFilter()
    {
        $stream = $this->createStream();

        $first = StreamFilter\append($stream, function ($chunk) {
            return $chunk . '?';
        }, STREAM_FILTER_WRITE);

        StreamFilter\append($stream, function ($chunk) {
            return $chunk . '!';
        }, STREAM_FILTER_WRITE);

        StreamFilter\remove($first);

        fwrite($stream, 'hello');
        rewind($stream);

        $this->assertEquals('hello!', stream_get_contents($stream));

        fclose($stream);
    }

    public function testAppendFunDechunk()
    {
        if (defined('HHVM_VERSION')) $this->markTestSkipped('Not supported on HHVM (dechunk filter does not exist)');

        $stream = $this->createStream();

        StreamFilter\append($stream, StreamFilter\fun('dechunk'), STREAM_FILTER_WRITE);

        fwrite($stream, "2\r\nhe\r\n");
        fwrite($stream, "3\r\nllo\r\n");
        fwrite($stream, "0\r\n\r\n");
        rewind($stream);

        $this->assertEquals('hello', stream_get_contents($stream));

        fclose($stream);
    }

    public function testAppendThrows()
    {
        $stream = $this->createStream();
        $this->createErrorHandler($errors);

        StreamFilter\append($stream, function ($chunk) {
            throw new \DomainException($chunk);
        });

        fwrite($stream, 'test');

        $this->removeErrorHandler();
        $this->assertCount(1, $errors);
        $this->assertContainsString('test', $errors[0]);
    }

    /**
     * @doesNotPerformAssertions
     */
    public function testAppendThrowsDuringEnd()
    {
        $stream = $this->createStream();
        $this->createErrorHandler($errors);

        StreamFilter\append($stream, function ($chunk = null) {
            if ($chunk === null) {
                throw new \DomainException('end');
            }
            return $chunk;
        });

        fclose($stream);

        $this->removeErrorHandler();

        // We can only assert we're not seeing an exception here…
        // * php 5.3-5.6 sees one error here
        // * php 7 does not see any error here
        // * hhvm sees the same error twice
        //
        // If you're curious:
        //
        // var_dump($errors);
        // $this->assertCount(1, $errors);
        // $this->assertContains('end', $errors[0]);
    }

    public function testAppendThrowsShouldTriggerEnd()
    {
        $stream = $this->createStream();
        $this->createErrorHandler($errors);

        $ended = false;
        StreamFilter\append($stream, function ($chunk = null) use (&$ended) {
            if ($chunk === null) {
                $ended = true;
                return '';
            }
            throw new \DomainException($chunk);
        });

        $this->assertEquals(false, $ended);
        fwrite($stream, 'test');
        $this->assertEquals(true, $ended);

        $this->removeErrorHandler();
        $this->assertCount(1, $errors);
        $this->assertContainsString('test', $errors[0]);
    }

    public function testAppendThrowsShouldTriggerEndButIgnoreExceptionDuringEnd()
    {
        //$this->markTestIncomplete();
        $stream = $this->createStream();
        $this->createErrorHandler($errors);

        StreamFilter\append($stream, function ($chunk = null) {
            if ($chunk === null) {
                $chunk = 'end';
                //return '';
            }
            throw new \DomainException($chunk);
        });

        fwrite($stream, 'test');

        $this->removeErrorHandler();
        $this->assertCount(1, $errors);
        $this->assertContainsString('test', $errors[0]);
    }

    public function testAppendThrowsForInvalidEncodingAndUnsetsUsedErrorHandler()
    {
        $handler = set_error_handler(function () { });

        restore_error_handler();

        try {
            StreamFilter\append(false, function () { });
        } catch (\TypeError $e) {
            // handle Error to unset Error handler afterwards (PHP >= 8.0)
        } catch (\RunTimeException $e) {
            // handle Error to unset Error handler afterwards (PHP < 8.0)
        }

        $checkHandler = set_error_handler(function () { });
        restore_error_handler();

        $this->assertEquals($handler, $checkHandler);
    }

    public function testAppendInvalidStreamIsRuntimeErrorWithoutCallingCustomErrorHandler()
    {
        if (PHP_VERSION >= 8) $this->markTestSkipped('Not supported on PHP 8+ (PHP 8 throws TypeError automatically)');

        $this->setExpectedException('RuntimeException');
        if (defined('HHVM_VERSION')) $this->markTestSkipped('Not supported on HHVM (does not reject invalid stream)');

        $error = null;
        set_error_handler(function ($_, $errstr) use (&$error) {
            $error = $errstr;
        });

        try {
            StreamFilter\append(false, function () { });
        } catch (\RuntimeException $e) {
            restore_error_handler();
            $this->assertNull($error);
            throw $e;
        }
    }

    public function testPrependThrowsForInvalidEncodingAndUnsetsUsedErrorHandler()
    {
        $handler = set_error_handler(function () { });

        restore_error_handler();

        try {
            StreamFilter\prepend(false, function () { });
        } catch (\TypeError $e) {
            // handle Error to unset Error handler afterwards (PHP >= 8.0)
        } catch (\RunTimeException $e) {
            // handle Error to unset Error handler afterwards (PHP < 8.0)
        }

        $checkHandler = set_error_handler(function () { });
        restore_error_handler();

        $this->assertEquals($handler, $checkHandler);
    }

    public function testPrependInvalidStreamIsRuntimeErrorWithoutCallingCustomErrorHandler()
    {
        if (PHP_VERSION >= 8) $this->markTestSkipped('Not supported on PHP 8+ (PHP 8 throws TypeError automatically)');

        $this->setExpectedException('RuntimeException');
        if (defined('HHVM_VERSION')) $this->markTestSkipped('Not supported on HHVM (does not reject invalid stream)');

        $error = null;
        set_error_handler(function ($_, $errstr) use (&$error) {
            $error = $errstr;
        });

        try {
            StreamFilter\prepend(false, function () { });
        } catch (\RuntimeException $e) {
            restore_error_handler();
            $this->assertNull($error);
            throw $e;
        }
    }

    public function testRemoveThrowsForInvalidEncodingAndUnsetsUsedErrorHandler()
    {
        $handler = set_error_handler(function () { });

        restore_error_handler();

        try {
            StreamFilter\remove(false);
        } catch (\TypeError $e) {
            // handle Error to unset Error handler afterwards (PHP >= 8.0)
        } catch (\RunTimeException $e) {
            // handle Error to unset Error handler afterwards (PHP < 8.0)
        }

        $checkHandler = set_error_handler(function () { });
        restore_error_handler();

        $this->assertEquals($handler, $checkHandler);
    }

    public function testRemoveInvalidFilterIsRuntimeErrorWithoutCallingCustomErrorHandler()
    {
        if (PHP_VERSION >= 8) $this->markTestSkipped('Not supported on PHP 8+ (PHP 8 throws TypeError automatically)');

        $this->setExpectedException('RuntimeException', 'Unable to remove filter: stream_filter_remove() expects parameter 1 to be resource, ');
        if (defined('HHVM_VERSION')) $this->markTestSkipped('Not supported on HHVM (does not reject invalid filters)');

        $error = null;
        set_error_handler(function ($_, $errstr) use (&$error) {
            $error = $errstr;
        });

        try {
            StreamFilter\remove(false);
        } catch (\RuntimeException $e) {
            restore_error_handler();
            $this->assertNull($error);
            throw $e;
        }
    }

    /**
     * @depends testAppendEndEventWillBeCalledOnRemove
     */
    public function testRemoveThrowsWhenAppendThrowsOnEvent()
    {
        if (PHP_VERSION < 7 || defined('HHVM_VERSION')) $this->markTestSkipped('Not supported on legacy PHP (engine crashes)');

        $stream = $this->createStream();

        $filter = StreamFilter\append($stream, function ($chunk = null) {
            if ($chunk === null) {
                throw new \DomainException();
            }
            return $chunk;
        });

        $this->setExpectedException('RuntimeException', 'Unable to remove filter: stream_filter_remove(): Unable to flush filter, not removing');
        StreamFilter\remove($filter);
    }

    public function testRemoveRestoresErrorHandlerWhenCallbackThrowsErrorOnEndEvent()
    {
        if (PHP_VERSION < 7 || defined('HHVM_VERSION')) $this->markTestSkipped('Not supported on legacy PHP (no Error class)');

        $stream = $this->createStream();
        $filter = StreamFilter\append($stream, function ($chunk = null) {
            if ($chunk === null) {
                throw new \Error('end');
            }
            return $chunk;
        }, STREAM_FILTER_WRITE);

        $handler = function () { };
        set_error_handler($handler);

        $error = null;
        try {
            StreamFilter\remove($filter);
        } catch (\Error $e) {
            $error = $e;
        }

        $current = set_error_handler('var_dump');
        restore_error_handler();
        restore_error_handler();

        $this->assertInstanceOf('Error', $error);
        $this->assertSame('end', $error->getMessage());
        $this->assertSame($handler, $current);
    }

    public function testRemoveRestoresErrorHandlerWhenCustomFilterThrowsException()
    {
        if (PHP_VERSION < 7 || defined('HHVM_VERSION')) $this->markTestSkipped('Not supported on legacy PHP (engine crashes)');

        stream_filter_register('test.throwing', __NAMESPACE__ . '\ThrowingFilter');

        $stream = $this->createStream();
        $filter = stream_filter_append($stream, 'test.throwing', STREAM_FILTER_WRITE);

        $handler = function () { };
        set_error_handler($handler);

        $exception = null;
        try {
            StreamFilter\remove($filter);
        } catch (\DomainException $e) {
            $exception = $e;
        }

        $current = set_error_handler('var_dump');
        restore_error_handler();
        restore_error_handler();

        $this->assertInstanceOf('DomainException', $exception);
        $this->assertSame($handler, $current);
    }

    public function testInvalidCallbackIsInvalidArgument()
    {
        $this->setExpectedException('InvalidArgumentException');
        $stream = $this->createStream();

        StreamFilter\append($stream, 'a-b-c');
    }

    public function testPrependInvalidCallbackIsInvalidArgument()
    {
        $this->setExpectedException('InvalidArgumentException');
        $stream = $this->createStream();

        StreamFilter\prepend($stream, 'a-b-c');
    }

    public function testAppendInvalidCallbackRestoresErrorHandler()
    {
        $stream = $this->createStream();

        $handler = function () { };
        set_error_handler($handler);

        $exception = null;
        try {
            StreamFilter\append($stream, 'a-b-c');
        } catch (\InvalidArgumentException $e) {
            $exception = $e;
        }

        $current = set_error_handler('var_dump');
        restore_error_handler();
        restore_error_handler();

        $this->assertInstanceOf('InvalidArgumentException', $exception);
        $this->assertSame($handler, $current);
    }

    public function testPrependInvalidCallbackRestoresErrorHandler()
    {
        $stream = $this->createStream();

        $handler = function () { };
        set_error_handler($handler);

        $exception = null;
        try {
            StreamFilter\prepend($stream, 'a-b-c');
        } catch (\InvalidArgumentException $e) {
            $exception = $e;
        }

        $current = set_error_handler('var_dump');
        restore_error_handler();
        restore_error_handler();

        $this->assertInstanceOf('InvalidArgumentException', $exception);
        $this->assertSame($handler, $current);
    }

    public function testAppendRestoresErrorHandlerWhenCallbackThrowsErrorForBufferedData()
    {
        if (PHP_VERSION < 7 || defined('HHVM_VERSION')) $this->markTestSkipped('Not supported on legacy PHP (no Error class)');

        // reading a single byte from a file buffers more data, which is passed to the filter right away
        $stream = fopen(__FILE__, 'r');
        fgetc($stream);

        $handler = function () { };
        set_error_handler($handler);

        $error = null;
        try {
            StreamFilter\append($stream, function ($chunk) {
                throw new \Error('buffered');
            }, STREAM_FILTER_READ);
        } catch (\Error $e) {
            $error = $e;
        }

        $current = set_error_handler('var_dump');
        restore_error_handler();
        restore_error_handler();

        $this->assertInstanceOf('Error', $error);
        $this->assertSame('buffered', $error->getMessage());
        $this->assertSame($handler, $current);
    }

    public function testPrependRestoresErrorHandlerWhenLoadingCallbackClassThrowsError()
    {
        if (PHP_VERSION < 7 || defined('HHVM_VERSION')) $this->markTestSkipped('Not supported on legacy PHP (no Error class)');

        $stream = $this->createStream();

        $loader = function () {
            throw new \Error('loading');
        };
        spl_autoload_register($loader);

        $handler = function () { };
        set_error_handler($handler);

        $error = null;
        try {
            StreamFilter\prepend($stream, 'UnknownClass::method', STREAM_FILTER_WRITE);
        } catch (\Error $e) {
            $error = $e;
        }

        $current = set_error_handler('var_dump');
        restore_error_handler();
        restore_error_handler();
        spl_autoload_unregister($loader);

        $this->assertInstanceOf('Error', $error);
        $this->assertSame('loading', $error->getMessage());
        $this->assertSame($handler, $current);
    }

    private function createStream()
    {
        return fopen('php://memory', 'r+');
    }

    private function createErrorHandler(&$errors)
    {
        $errors = array();
        set_error_handler(function ($_, $message) use (&$errors) {
            $errors []= $message;
        });
    }

    private function removeErrorHandler()
    {
        restore_error_handler();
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

    public function assertContainsString($needle, $haystack)
    {
        if (method_exists($this, 'assertStringContainsString')) {
            $this->assertStringContainsString($needle, $haystack);
        } else {
            $this->assertContains($needle, $haystack);
        }
    }
}
