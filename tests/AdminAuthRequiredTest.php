<?php

namespace Ycore\Tests;

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use Ycore\Http\Controllers\Admin\AuthCheckController;
use Ycore\Http\Controllers\Admin\CategoryRouteController;
use Ycore\Http\Controllers\Admin\LoginCheckController;
use Ycore\Http\Middleware\admin\Auth;

/**
 * 后台接口必须登录（2026-12-05 安全扫描：CategoryRouteController 未登录可删除、重建栏目路由）。
 * 新增后台控制器忘了继承 LoginCheckController / AuthCheckController 时，这里会失败。
 */
class AdminAuthRequiredTest extends TestCase
{
    /** 本来就不需要登录的：登录、验证码、基类；InstallController 的路由已注释掉。 */
    private const PUBLIC_CONTROLLERS = [
        'BaseController', 'LoginController', 'CaptchaController', 'InstallController',
        'LoginCheckController', 'AuthCheckController',
    ];

    public function testEveryAdminControllerRequiresLogin(): void
    {
        $files = glob(__DIR__ . '/../Http/Controllers/Admin/*Controller.php');
        $this->assertNotEmpty($files);
        $missing = [];
        foreach ($files as $file) {
            $name = basename($file, '.php');
            if (in_array($name, self::PUBLIC_CONTROLLERS, true)) {
                continue;
            }
            $class = 'Ycore\\Http\\Controllers\\Admin\\' . $name;
            if (!is_subclass_of($class, LoginCheckController::class)) {
                $missing[] = $name;
            }
        }
        $this->assertSame([], $missing, '这些后台控制器没有继承 LoginCheckController，未登录就能调用');
    }

    public function testCategoryRouteControllerRequiresCategoryPermission(): void
    {
        $this->assertTrue(is_subclass_of(CategoryRouteController::class, AuthCheckController::class));
        $class = new \Nette\Reflection\ClassType(CategoryRouteController::class);
        foreach (['getControllerList', 'getActionList', 'CreateChannelRoute', 'destroy'] as $method) {
            $auth = $class->getMethod($method)->getAnnotation('Auth');
            $this->assertSame('attach', $auth['type'] ?? null, $method);
            $this->assertSame('/api/admin/category/categoryUpdate', $auth['value'] ?? null, $method);
        }
    }

    /** 依附权限：有栏目编辑权限放行，没有返回 51；超级管理员直接放行。 */
    public function testAttachAnnotationChecksTheAttachedRule(): void
    {
        $app = new Container();
        Container::setInstance($app);
        Facade::setFacadeApplication($app);
        $app->instance(\Illuminate\Contracts\Routing\ResponseFactory::class, new class {
            public function json($data) { return new \Illuminate\Http\JsonResponse($data); }
        });
        $db = new Manager($app);
        $db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $db->setAsGlobal();
        $db->bootEloquent();
        $schema = $db->schema();
        $schema->create('role', function ($t) { $t->id(); $t->timestamps(); $t->string('title'); $t->string('rules'); });
        $schema->create('rules', function ($t) { $t->id(); $t->timestamps(); $t->string('title'); $t->string('rule'); $t->string('group_name'); });
        $db->table('rules')->insert([
            ['id' => 1, 'title' => '栏目编辑', 'rule' => '/api/admin/category/categoryUpdate', 'group_name' => '栏目'],
            ['id' => 2, 'title' => '文章列表', 'rule' => '/api/admin/article/list', 'group_name' => '文章'],
        ]);
        $db->table('role')->insert([
            ['id' => 5, 'title' => '编辑栏目', 'rules' => '1,2'],
            ['id' => 6, 'title' => '只看文章', 'rules' => '2'],
        ]);

        $call = function (int $roleId) use ($app): string {
            $app->instance('adminInfo', ['role_id' => $roleId]);
            $route = new Route(['POST'], 'api/admin/category_route/destroy', ['controller' => CategoryRouteController::class . '@destroy']);
            $request = Request::create('/api/admin/category_route/destroy', 'POST');
            $request->setRouteResolver(function () use ($route) { return $route; });
            $response = (new Auth())->handle($request, function () { return 'passed'; });
            return is_string($response) ? $response : (string)$response->getData(true)['code'];
        };

        $this->assertSame('passed', $call(0), '超级管理员');
        $this->assertSame('passed', $call(5), '有栏目编辑权限');
        $this->assertSame('51', $call(6), '没有栏目编辑权限必须被拒');
    }
}
