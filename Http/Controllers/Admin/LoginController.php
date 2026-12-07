<?php

namespace Ycore\Http\Controllers\Admin;


use Ycore\Tool\Json;
use Ycore\Models\Admin;

class LoginController extends BaseController
{

    /**
     * 用户不存在时也做一次密码哈希比对，让「用户不存在」和「密码错误」耗时接近，避免按响应时间判断用户名是否存在。
     * 这是随机串的 bcrypt 哈希，不对应任何账号。
     */
    private const DUMMY_PASSWORD_HASH = '$2y$10$SZ4l8oLkTmbPR.tjcghcauRKes8/CYGIJwMfJiOLsZ27rWEE6HChO';

    /**
     * 后台登录
     *
     * 2026-12-07 安全修复：
     * - 验证码：会话里没有验证码（没取过图，或上一次登录尝试后已清掉）时，原来不填验证码也能通过；
     *   现在两边都必须是非空字符串才比较。验证码错误时不再把正确的验证码返回给前端。
     * - 用户不存在、密码错误统一提示「用户名或密码错误」，禁用提示只在密码正确后给出。
     * - 登录成功先更换会话 ID 再写入 admin_id（防会话固定）；返回随机串给前端当登录标记（前端存到 localStorage 的 token），
     *   原来返回的是验证码本身。
     * Create by Peter Yang
     * 2022-06-20 16:27:26
     * @return string
     */
    function login()
    {


        try {

            $post = request()->input();

            $username = $post['username'] ?? null;

            $password = $post['password'] ?? null;

            //验证码
            $captcha = $post['captcha'] ?? null;


            $realCaptcha = session()->get('captcha');

            $captchaDebugPass = config('app.env') === 'local'
                && config('app.debug') === true
                && config('debugbar.enabled') === true;

            if (!$captchaDebugPass && !self::captchaMatches($captcha, $realCaptcha)) {

                return Json::code(2, '验证码错误！');
            }

            if (!is_string($username) || $username === '' || !is_string($password) || $password === '') {

                return Json::code(2, '用户名或密码错误！');
            }

            $re = Admin::where('username', $username)->first();


            if (!$re) {

                \Hash::check($password, self::DUMMY_PASSWORD_HASH);

                return Json::code(2, '用户名或密码错误！');
            }


            if (!\Hash::check($password, $re->password)) {


                return Json::code(2, '用户名或密码错误！');

            }

            if ($re->status === 2) {


                return Json::code(2, '该账号已被禁用，请联系管理员！');
            }

            //防会话固定：登录成功换一个新的会话 ID，旧 ID 作废
            session()->regenerate(true);

            session()->put('admin_id', $re->id);

            return Json::code(1, '登录成功！', \Illuminate\Support\Str::random(32));


        } finally {


            session()->forget('captcha');

        }


    }


    /**
     * 退出登录：销毁服务端会话。原来前端只删 localStorage 里的 token，会话 cookie 仍然有效。
     * 2026-12-07
     * @return string
     */
    function logout()
    {

        session()->invalidate();

        session()->regenerateToken();

        return Json::code(1, '已退出登录');
    }


    /**
     * 提交的验证码和会话里的验证码都必须是非空字符串，忽略大小写比较。
     */
    public static function captchaMatches($input, $real): bool
    {
        if (!is_string($input) || !is_string($real) || $input === '' || $real === '') {
            return false;
        }

        return hash_equals(strtolower($real), strtolower($input));
    }

}
