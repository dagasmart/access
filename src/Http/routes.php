<?php

use DagaSmart\Access\Http\Controllers;
use DagaSmart\Access\Http\Middleware;
use DagaSmart\BizAdmin\Middleware\Authenticate;
use DagaSmart\BizAdmin\Middleware\Permission;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;

Route::group([
    'prefix' => 'extension',
    'middleware' => [Middleware\Middleware::class],
], function (Router $router) {

    $router->group([
        'prefix' => 'access',
    ], function (Router $router) {

        $router->get('organization/{organization_id}/facility/options', [Controllers\AccessDeviceController::class, 'options']);
        $router->get('organization/{organization_id}/permission/data', [Controllers\AccessPermissionController::class, 'permissionData']);
        $router->get('organization/{organization_id}/facility/{facility_id}/device/all', [Controllers\AccessDeviceController::class, 'deviceAll']);
        $router->get('organization/{organization_id}/department/{department_id}/user/{user_type}/all', [Controllers\AccessUserController::class, 'userAll']);
        $router->get('organization/{organization_id}/department/{department_id}/grade/{grade_id}/classes/{classes_id}/user/{user_type}/is_boarder/{is_boarder}/all', [Controllers\AccessUserController::class, 'userAll']);

        // 获取用户/一键导入
        $router->get('organization/{organization_id}/{grade_id}/{classes_id}/{department_id}/{user_type}/user', [Controllers\AccessUserController::class, 'getAccessUser']);
        $router->put('user/import', [Controllers\AccessUserController::class, 'userImport']);

        $router->get('user/{id_card}/check', [Controllers\AccessUserController::class, 'AccessUserCheck']);


        $router->get('organization/{organization_id}/permission/all', [Controllers\AccessPermissionController::class, 'permissionAll']);
        $router->get('organization/{organization_id}/permission/{id}/code', [Controllers\AccessPermissionController::class, 'permissionCode']);
        // 下发用户人脸
        $router->put('dispatch/user/{id}/face/publish', [Controllers\AccessDispatchController::class, 'userFacePublish']);

        $router->resource('permission', Controllers\AccessPermissionController::class);
        $router->resource('dispatch', Controllers\AccessDispatchController::class);
        $router->resource('device', Controllers\AccessDeviceController::class);
        $router->resource('user', Controllers\AccessUserController::class);
        $router->resource('log', Controllers\AccessLogController::class);

    });

});
