<?php

namespace Ycore\Http\Controllers\Admin;

use Ycore\Models\CategoryRoute;
use Ycore\Tool\Json;

/**
 * 栏目路由管理。2026-12-05 起必须登录：原来继承普通 Controller，未登录就能删除、重建栏目路由（安全扫描发现）。
 * 依附「栏目编辑」权限：能编辑栏目的角色就能维护栏目路由，超级管理员不受限。
 */
class CategoryRouteController extends AuthCheckController
{


    /**
     * @Auth(type='attach',value='/api/admin/category/categoryUpdate')
     */
    function getControllerList()
    {

        $type = request()->input('type');


        if ($type === 1) {

            $list = \Storage::disk('http')->files('Controllers/Pc');

        } else {

            $list = \Storage::disk('http')->files('Controllers/Mobile');
        }


        return Json::code(1, 'success', $list);

    }


    /**
     * 获取方法列表
     * Create by Peter Yang
     * 2022-08-26 19:46:50
     * @return string
     * @throws \ReflectionException
     * @Auth(type='attach',value='/api/admin/category/categoryUpdate')
     */
    function getActionList()
    {

//        $type = request()->input('type');

        $controller = request()->input('controller');


        try {

            return Json::code(1, 'success',
                $this->getClassMethods("\App\Http\\" . str_replace('.php', '', str_replace("/", "\\", $controller))));


        } catch (\Exception $exception) {


            return Json::code(1, "\App\Http\\" . str_replace("/", "\\", $controller));
        }


    }


    /**
     * 获取类的所有方法
     * Create by Peter Yang
     * 2022-08-26 19:45:07
     * @param string $className
     * @return array
     * @throws \ReflectionException
     */
    protected function getClassMethods(string $className): array
    {

        $rt = new \ReflectionClass($className);


//        $rt = new \ReflectionClass("\App\Http\Controllers\Pc\Game");


        $pClass = $rt->getParentClass();

        $pArr = [];

        foreach ($pClass->getMethods() as $v) {


            $pArr[] = $v->getName();

        }


        $arr = [];

        foreach ($rt->getMethods() as $v) {


            $arr[] = $v->getName();
        }

        return array_diff($arr, $pArr);

    }


    /**
     * @Auth(type='attach',value='/api/admin/category/categoryUpdate')
     */
    function CreateChannelRoute()
    {


        \Artisan::call('CreateRoute');

        return Json::code(1, 'success');
    }


    /**
     * @Auth(type='attach',value='/api/admin/category/categoryUpdate')
     */
    function destroy()
    {

        $id = request()->input('id');

        $id = (int)$id;

        CategoryRoute::destroy($id);

        return Json::code(1, 'success');

    }


}
