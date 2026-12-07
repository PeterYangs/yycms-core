<?php

namespace Ycore\Http\Middleware\third;

use Closure;
use Illuminate\Http\Request;
use Ycore\Models\AccessKey;
use Ycore\Tool\Signature;

class CheckSignature
{
    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse) $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        $va = \Validator::make($request->query(), [
            'time' => 'required|date_format:Y-m-d H:i:s',
            'echostr' => 'required|min:16|max:32',
            'appid' => 'required|max:100',
            'signature' => 'required'
        ]);

        if ($va->fails()) {
            return response(Signature::fail(Signature::PARAMS_ERROR, $va->errors()->first()));
        }

        // 时间窗口：2026-12-07 前是 ±50 分钟，且用 env() 判断（有配置缓存时 env() 返回 null，时间检查会被整个跳过）。
        // 苏4 实测 soft 发来的 time 与站点时间相差最多 6 秒，收紧到默认 ±5 分钟，可用 SIGNATURE_TIME_WINDOW 调整。
        $window = self::timeWindow();
        if (config('app.debug') !== true) {
            $diff = time() - strtotime($request->get('time'));
            if ($diff > $window || $diff < -$window) {
                return response(Signature::fail(Signature::TIME_CHECK_ERROR, "时间验证错误"));
            }
        }

        // 只接受启用中的密钥：后台把密钥设为禁用（status=2）后必须立即失效。
        $rule = AccessKey::where('app_id', $request->get('appid'))->where('status', 1)->first();
        if (!$rule) {
            return response(Signature::fail(Signature::PARAMS_ERROR, '无此appid'));
        }

        if (!Signature::decrypt($request->get('time'), $request->get('echostr'), $request->get('appid'), $rule->app_secret, $request->get('signature'))) {

            return response(Signature::fail(Signature::SIGNATURE_ERROR, "签名错误"));
        }

        // 防重放：同一个 appid + echostr 在时间窗口内只能用一次。签名在 URL 里、会进访问日志，
        // 没有这一步，拿到日志的人可以在窗口内原样重发。soft 每次请求都现生成 echostr；
        // nginx 的 http→https 301 不进 PHP，不会被误判（2026-12-07 苏4 日志核对）。
        $nonceKey = 'third_signature_nonce:' . sha1($rule->app_id . '|' . $request->get('echostr'));
        if (!\Cache::add($nonceKey, 1, now()->addSeconds($window * 2 + 60))) {
            return response(Signature::fail(Signature::SIGNATURE_ERROR, "签名已使用"));
        }

        //刷新appid最后使用时间
        $rule->last_use = now();
        $rule->save();

        return $next($request);
    }

    public static function timeWindow(): int
    {
        $window = (int)env('SIGNATURE_TIME_WINDOW', 300);

        return $window >= 30 ? $window : 300;
    }
}
