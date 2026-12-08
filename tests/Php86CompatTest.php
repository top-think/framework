<?php

namespace think\tests;

use Mockery as m;
use PHPUnit\Framework\TestCase;
use think\Env;
use think\File;
use think\Lang;
use think\Request;
use think\Route;
use think\exception\FileException;
use think\route\Dispatch;
use think\route\RuleGroup;
use think\route\Url;

/**
 * PHP 8.6 兼容性回归测试
 *
 * 覆盖 PHP 8.6 的以下行为变化：
 * 1. is_subclass_of() 传入字符串且 $allow_string 为 false 时触发弃用告警
 * 2. parse_str() / getenv() 参数包含 NUL 字节时抛出 ValueError
 * 3. is_file() 等文件函数参数包含 NUL 字节时抛出 ValueError
 * 4. http_build_query() 直接传入对象值时触发弃用告警
 *
 * 这些用例在 PHP 8.0 ~ 8.6 上结果一致。
 */
class Php86CompatTest extends TestCase
{
    use InteractsWithApp;

    /**
     * 捕获到的弃用告警
     * @var array
     */
    protected $deprecations = [];

    protected function setUp(): void
    {
        $this->prepareApp();

        $this->deprecations = [];
        set_error_handler(function ($errno, $errstr, $errfile = '', $errline = 0) {
            // 只记录框架自身源码触发的弃用，忽略 vendor 依赖（如 mockery）的弃用
            if ((E_DEPRECATED === $errno || E_USER_DEPRECATED === $errno)
                && false !== strpos($errfile, DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'think' . DIRECTORY_SEPARATOR)
            ) {
                $this->deprecations[] = $errstr . ' (' . $errfile . ':' . $errline . ')';
            }
            return true;
        }, E_ALL);
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        m::close();
    }

    protected function assertNoDeprecation()
    {
        $this->assertSame([], $this->deprecations, '不应触发弃用告警');
    }

    /**
     * 分组规则为字符串时不应触发 is_subclass_of() 弃用告警
     */
    public function testGroupWithStringRuleDoesNotTriggerDeprecation()
    {
        $this->config->shouldReceive('get')->with('route')->andReturn([]);
        $route = new Route($this->app);

        $group = new RuleGroup($route, null, 'api', Php86CompatDispatch::class, true);

        $this->assertSame('api', $group->getName());
        $this->assertNoDeprecation();
    }

    /**
     * 环境变量名包含 NUL 字节时返回默认值而不是抛出 ValueError
     */
    public function testEnvWithNullByteNameReturnsDefault()
    {
        $env = new Env();

        $this->assertSame('default', $env->get("APP\0NAME", 'default'));
        $this->assertNoDeprecation();
    }

    /**
     * 文件路径包含 NUL 字节时抛出框架自身的 FileException
     */
    public function testFileWithNullBytePathThrowsFileException()
    {
        $this->expectException(FileException::class);

        new File("some\0file.txt");
    }

    /**
     * 语言文件路径包含 NUL 字节时忽略该文件
     */
    public function testLangLoadIgnoresNullBytePath()
    {
        $lang = new Lang($this->app);

        $this->assertSame([], $lang->load("lang\0file.php", 'zh-cn'));
        $this->assertNoDeprecation();
    }

    /**
     * form-urlencoded 请求体包含 NUL 字节时按 PHP 8.5 的行为在 NUL 处截断
     */
    public function testFormUrlEncodedBodyWithNullByte()
    {
        $request = m::mock(Request::class)->makePartial();
        $request->shouldReceive('contentType')->andReturn('application/x-www-form-urlencoded');

        $method = new \ReflectionMethod(Request::class, 'getInputData');
        $method->setAccessible(true);

        $data = $method->invoke($request, "a=1&b=2\0c=3");

        $this->assertSame(['a' => '1', 'b' => '2'], $data);
        $this->assertNoDeprecation();
    }

    /**
     * URL 查询串包含 NUL 字节时按 PHP 8.5 的行为在 NUL 处截断
     */
    public function testUrlQueryWithNullByte()
    {
        $this->config->shouldReceive('get')->with('route')->andReturn([]);
        $route = new Route($this->app);
        $url   = new Url($route, $this->app);

        $method = new \ReflectionMethod(Url::class, 'parseQuery');
        $method->setAccessible(true);

        $this->assertSame(['a' => '1', 'b' => '2'], $method->invoke($url, "a=1&b=2\0c=3"));
        $this->assertSame(['a' => '1'], $method->invoke($url, "a=1\0b=2"));
        $this->assertSame([], $method->invoke($url, "\0a=1"));
        $this->assertNoDeprecation();
    }

    /**
     * URL 参数包含对象时不应触发 http_build_query() 弃用告警，且结果保持不变
     */
    public function testUrlVarsWithObjectDoesNotTriggerDeprecation()
    {
        $this->config->shouldReceive('get')->with('route')->andReturn([]);
        $route = new Route($this->app);
        $url   = new Url($route, $this->app);

        $object       = new \stdClass();
        $object->x    = 'y';
        $nested       = new \stdClass();
        $nested->n    = 'm';

        $method = new \ReflectionMethod(Url::class, 'normalizeQueryVars');
        $method->setAccessible(true);

        $vars = $method->invoke($url, ['k' => $object, 'arr' => ['inner' => $nested]]);

        $this->assertSame(['k' => ['x' => 'y'], 'arr' => ['inner' => ['n' => 'm']]], $vars);
        $this->assertSame('k%5Bx%5D=y&arr%5Binner%5D%5Bn%5D=m', http_build_query($vars));
        $this->assertNoDeprecation();
    }
}

class Php86CompatDispatch extends Dispatch
{
    public function exec()
    {
    }
}
