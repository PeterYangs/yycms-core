<?php

namespace Ycore\Console;


use Illuminate\Console\Command;
use Ycore\Models\Category;


class CreateRoute extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'CreateRoute';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '生成路由';


    /**
     * 2026-12-07 安全修复：路由、别名原来直接拼进单引号字符串，再写成会被加载的 PHP 文件，
     * 后台栏目路由里带一个单引号就能注入任意 PHP。现在一律用 var_export() 生成字符串字面量，栏目 id 强制转整数。
     */
    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {


        $list = Category::with('category_route')->has('category_route')->get();


        $pcRoute = "<?php \n";
        $mobileRoute = "<?php \n";

        foreach ($list as $vo) {


            foreach ($vo->category_route as $vv) {


                if ($vv->tag === "detail") {


                    if ($vv->type === 1) {


                        if ($vv->is_main === 1) {

                            \Cache::put('category:detail:pc_' . $vo->id, $vv->route);
                        }


                        $pcRoute .= "Route::get(" . var_export('/' . $vv->route, true) . ", make(\Ycore\Http\Controllers\Pc\Detail::class , 'detail', []))->setDefaults(['cid' => " . (int)$vo->id . ",'is_auto'=>1,'_type'=>'detail'])";

                    }

                    if ($vv->type === 2) {

                        if ($vv->is_main === 1) {

                            \Cache::put('category:detail:mobile_' . $vo->id, $vv->route);
                        }

                        $mobileRoute .= "Route::get(" . var_export('/' . $vv->route, true) . ", make(\Ycore\Http\Controllers\Mobile\Detail::class , 'detail', []))->setDefaults(['cid' => " . (int)$vo->id . ",'is_auto'=>1,'_type'=>'detail'])";

                    }


                }


                if ($vv->tag === "list") {


                    if ($vv->type === 1) {

                        if ($vv->is_main === 1) {

                            \Cache::put('category:list:pc_' . $vo->id, $vv->route);
                        }


                        $pcRoute .= "Route::get(" . var_export('/' . $vv->route, true) . ", make(\Ycore\Http\Controllers\Pc\Channel::class , 'channel', []))->setDefaults(['cid' => " . (int)$vo->id . ",'is_auto'=>1,'_type'=>'channel'])";

                    }

                    if ($vv->type === 2) {

                        if ($vv->is_main === 1) {

                            \Cache::put('category:list:mobile_' . $vo->id, $vv->route);
                        }


                        $mobileRoute .= "Route::get(" . var_export('/' . $vv->route, true) . ", make(\Ycore\Http\Controllers\Mobile\Channel::class , 'channel', []))->setDefaults(['cid' => " . (int)$vo->id . ",'is_auto'=>1,'_type'=>'channel'])";

                    }


                }


                if ($vv->type === 1) {


                    if ($vv->tag === "detail") {

                        $pcRoute .= "->middleware(\Ycore\Http\Middleware\home\StaticRender::class)";

                    }

                    if ($vv->alias) {

                        $pcRoute .= "->name(" . var_export((string)$vv->alias, true) . ")";
                    }

                    if ($pcRoute) {

                        $pcRoute .= ";\n\n";
                    }


                }


                if ($vv->type === 2) {


                    if ($vv->tag === "detail") {

                        $mobileRoute .= "->middleware(\Ycore\Http\Middleware\home\StaticRender::class)";

                    }

                    if ($vv->alias) {

                        $mobileRoute .= "->name(" . var_export((string)$vv->alias, true) . ")";
                    }

                    if ($mobileRoute) {

                        $mobileRoute .= ";\n\n";
                    }


                }


            }


        }


        file_put_contents(base_path('routes/channel/pc.php'), $pcRoute);
        file_put_contents(base_path('routes/channel/mobile.php'), $mobileRoute);


        return 0;
    }
}
