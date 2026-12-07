<?php

namespace Ycore\Http\Controllers\Admin;

use Ramsey\Uuid\Uuid;
use Ycore\Service\Upload\Upload;
use Ycore\Tool\Json;
use DebugBar\DebugBar;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Facades\Image;

class UploadController extends LoginCheckController
{


    /**
     * 上传普通图片
     * @return false|string
     */
    function uploadNormal(Upload $upload)
    {


        $all_file = request()->allFiles();

        //是否添加水印
        $watermark = request()->input('watermark') === "1";

        $upload_path = request()->input('upload_path', "");

        $file_array = $upload->upload($all_file, $upload_path, $watermark);


        return Json::code(1, 'success', $file_array);


    }


    /**
     * 百度编辑器上传
     *
     * Create by PeterYang
     * 2020/08/06 20:32:56
     * Email:904801074@qq.com
     */
    function ueditor(Upload $upload)
    {

        if (env('APP_DEBUG') === true) {
            \Debugbar::disable();
        }

        $all_file = request()->allFiles();

        return $upload->ueditor($all_file);


    }


    /**
     * 大文件分块上传最多多少块。前端每块 512KB，10000 块约 5GB。
     */
    private const CHUNK_MAX_TOTAL = 10000;

    /**
     * 上传会话有效期（秒）。
     */
    private const CHUNK_SESSION_TTL = 21600;

    /**
     * 文件上传(大文件上传)
     *
     * 2026-12-07 安全修复：原来 dir_name、current 直接拼进路径，扩展名只看每次请求的 name，
     * 登录后台的账号可以用 dir_name=../../public/uploads、current=1.php 把 PHP 写进网站目录。
     * 现在：临时目录名只由服务端生成（UUID），和当前管理员、块数、扩展名一起记在缓存里；
     * 之后每一块都要和会话一致；块号、块数都是整数且有上限；合并前确认每一块都在。
     * Create by Peter Yang
     * 2023-07-16 11:45:06
     */
    function uploadFile()
    {

        $name = (string)request()->input('name', '');

        //获取文件拓展名
        $extension = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));

        $allowList = array_map(function ($v) {
            return strtolower(trim($v));
        }, explode(',', env('ALLOW_UPLOAD_TYPE', 'png,gif,jpg,jpeg,apk,zip')));

        if ($extension === '' || !in_array($extension, $allowList, true) || preg_match('/^[a-z0-9]{1,10}$/', $extension) !== 1) {

            return Json::code(2, '不允许上传该类型文件');
        }

        //切割文件对象
        $file = request()->file('file');

        if (!$file || !$file->isValid()) {

            return Json::code(2, '分块文件无效');
        }

        //上传总数、当前块数（从 1 开始）
        $total = self::chunkInt(request()->input('total'), self::CHUNK_MAX_TOTAL);

        $current = self::chunkInt(request()->input('current'), self::CHUNK_MAX_TOTAL);

        if ($total === null || $current === null || $current > $total) {

            return Json::code(2, '分块参数错误');
        }

        $adminId = (int)session()->get('admin_id');

        if ($current === 1) {

            //生成临时文件夹名称
            $dir_name = Uuid::uuid4()->toString();

            \Cache::put(self::chunkCacheKey($dir_name), [
                'admin_id' => $adminId,
                'total' => $total,
                'extension' => $extension,
            ], self::CHUNK_SESSION_TTL);

        } else {

            //临时文件夹名称：只接受服务端发出的 UUID
            $dir_name = (string)request()->input('dir_name', '');

            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $dir_name) !== 1) {

                return Json::code(2, '上传会话无效，请重新上传');
            }

            $session = \Cache::get(self::chunkCacheKey($dir_name));

            if (!is_array($session) || $session['admin_id'] !== $adminId || $session['total'] !== $total || $session['extension'] !== $extension) {

                return Json::code(2, '上传会话无效或已过期，请重新上传');
            }
        }

        $dir_path = storage_path('uploadTemp/' . $dir_name);

        if (!is_dir($dir_path) && !mkdir($dir_path, 0755, true) && !is_dir($dir_path)) {

            return Json::code(2, '创建临时目录失败');
        }

        //移动文件到大文件临时目录
        try {

            $file->move($dir_path, 'temp' . $current);

        } catch (\Throwable $exception) {

            return Json::code(2, '保存分块失败');
        }

        //上传完成，开始合并
        if ($current === $total) {

            for ($i = 1; $i <= $total; $i++) {

                if (!is_file($dir_path . '/temp' . $i)) {

                    return Json::code(2, '分块不完整，缺少第' . $i . '块，请重新上传');
                }
            }

            //上传文件夹名
            $upload_dir = date('Ymd');

            $target_dir = public_path('uploads/' . $upload_dir);

            if (!is_dir($target_dir) && !mkdir($target_dir, 0775, true) && !is_dir($target_dir)) {

                return Json::code(2, '创建上传目录失败');
            }

            //生成文件名称
            $fileName = uniqid() . '.' . $extension;

            $out = fopen($target_dir . '/' . $fileName, 'xb');

            if ($out === false) {

                return Json::code(2, '创建文件失败');
            }

            for ($i = 1; $i <= $total; $i++) {

                $in = fopen($dir_path . '/temp' . $i, 'rb');

                stream_copy_to_stream($in, $out);

                fclose($in);

                //删除临时文件
                unlink($dir_path . '/temp' . $i);
            }

            fclose($out);

            //删除临时文件夹
            @rmdir($dir_path);

            \Cache::forget(self::chunkCacheKey($dir_name));

            return Json::code(1, '上传成功', $upload_dir . '/' . $fileName);
        }


        return Json::code(1, 'success', ['dir_name' => $dir_name]);

    }


    private static function chunkCacheKey(string $dir_name): string
    {
        return 'admin_chunk_upload:' . $dir_name;
    }


    /**
     * 只接受 1..$max 的整数（字符串形式的十进制整数也可以）。
     */
    private static function chunkInt($value, int $max): ?int
    {
        if (is_int($value)) {
            $value = (string)$value;
        }

        if (!is_string($value) || preg_match('/^[1-9][0-9]{0,6}$/', $value) !== 1) {
            return null;
        }

        $value = (int)$value;

        return $value <= $max ? $value : null;
    }


}
