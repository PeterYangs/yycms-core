<?php

namespace Ycore\Http\Controllers\Admin;

use Ycore\Models\Admin;
use Ycore\Models\Role;
use Ycore\Models\Rules;
use Ycore\Tool\Json;

class AdminController extends AuthCheckController
{


    /**
     * 管理员新增和修改
     *
     * 2026-12-07 安全修复：
     * - 原来成功后把整个表单（含明文 password、repassword）返回给前端，现在只返回 id。
     * - 原来把整个表单直接写库，现在只写白名单字段：新增 username、email、password、nick_name、role_id，
     *   修改 email、nick_name、role_id，填了新密码才改密码；status 不能从这里改；不能改自己的角色。
     * - 编辑时填了新密码，同样要求至少 6 位、两次一致（原来编辑时不校验）。
     * Create by Peter Yang
     * 2022-06-17 15:30:58
     */
    function update()
    {


        $post = request()->post();

        $id = (int)($post['id'] ?? 0);

        $va = [
            'nick_name' => ['required'],
            'role_id' => ['nullable', 'integer'],
        ];


        if (!$id) {


            $va['password'] = ['required', 'string', 'min:6'];

            $va['repassword'] = ['required', 'string', 'min:6', 'same:password'];

            $va['username'] = ['required', 'string', 'min:3', 'unique:admin'];

            $va['email'] = ['required', 'email', 'unique:admin'];

        } else {

            $va['email'] = ['required', 'email'];

            //填了新密码才校验、才修改
            if (($post['password'] ?? '') !== '' && ($post['password'] ?? null) !== null) {

                $va['password'] = ['string', 'min:6'];

                $va['repassword'] = ['required', 'string', 'same:password'];
            }

        }


        $validator = \Validator::make($post, $va);


        if ($validator->fails()) {


            return Json::code(2, $validator->errors()->first());
        }


        if ($id) {

            $admin = Admin::where('id', $id)->first();

            if (!$admin) {

                return Json::code(2, '管理员不存在');
            }

            $data = \Illuminate\Support\Arr::only($post, ['email', 'nick_name', 'role_id']);

            if (isset($va['password'])) {

                $data['password'] = $post['password'];
            }

            //不能改自己的角色
            if ($id === (int)session()->get('admin_id')) {

                unset($data['role_id']);
            }

            $admin->update($data);

        } else {

            $admin = Admin::create(\Illuminate\Support\Arr::only($post, ['username', 'email', 'password', 'nick_name', 'role_id']));

        }


        return Json::code(1, 'success', ['id' => $admin->id]);


    }


    function list()
    {

        $list = Admin::with('role')->orderBy('id', 'desc');


        return Json::code(1, 'success', paginate($list, request()->input('p', 1)));

    }


    function detail()
    {

        $id = request()->input('id');

        $info = Admin::where('id', $id)->firstOrFail();


        return Json::code(1, 'success', $info);

    }


    function groupList()
    {


        $list = Rules::groupBy('group_name')->select('group_name')->get();


        $arr = [];

        foreach ($list as $value) {


            $arr[] = ['value' => $value->group_name];

        }

        return Json::code(1, 'success', $arr);

    }


    /**
     * Create by Peter Yang
     * 2022-06-20 15:58:30
     * @return string
     */
    function roleList()
    {


        return Json::code(1, 'success', Role::orderBy('id', 'desc')->get());
    }



    /**
     * @Auth(type='skip_auth')
     * 获取后台管理员信息
     * @return false|string
     */
    function info(){


        $user_info=resolve('adminInfo');



        $user_info['admin_key']=env('ADMIN_KEY');

        $user_info['site_name']=getOption("site_name","");

        return Json::code(1,'success',$user_info);


    }


    /**
     * @Auth(type='skip_auth')
     * 获取管理员列表
     */
    function getAdminList(){


        $list=Admin::all();

        return Json::code(1,'success',$list);

    }


}
