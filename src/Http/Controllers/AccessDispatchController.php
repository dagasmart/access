<?php

namespace DagaSmart\Access\Http\Controllers;

use DagaSmart\Access\Enums\Enum;
use DagaSmart\Access\Services\AccessDispatchService;
use DagaSmart\BizAdmin\Renderers\Form;
use DagaSmart\BizAdmin\Renderers\Page;
use DagaSmart\BizAdmin\Renderers\Panel;
use DagaSmart\BizAdmin\Support\Cores\AdminPipeline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 基础-分发类
 *
 * @property AccessDispatchService $service
 */
class AccessDispatchController extends AdminController
{
    protected string $serviceName = AccessDispatchService::class;

    /**
     * 入口方法，根据请求类型返回列表数据、导出或页面
     */
    public function index()
    {
        if ($this->actionOfGetData()) {
            return $this->response()->success($this->service->list());
        }

        if ($this->actionOfExport()) {
            return $this->export();
        }

        return $this->response()->success($this->page());
    }

    /**
     * 分发首页页面，左侧分类树，右侧分发列表
     */
    public function page(): Page
    {
        return amis()->Page()->body(
            amis()->Grid()->columns([
                amis()->Flex()->className('h-full')->items([
                    $this->tree(),
                ])->direction('column')->set('md', 3),
                amis()->Flex()->className('h-full')->items([
                    $this->list(),
                ])->set('md', 6),
                amis()->Flex()->className('h-full')->items([
                    $this->chart(),
                    $this->chart(),
                    $this->barChart(),
                ])->direction('column')->set('md', 3),
            ]),
        );
    }

    /**
     * 左侧分类导航，用于筛选右侧列表
     */
    public function tree()
    {
        return amis()->Card()->className('h-full')->body([
            amis()
                ->Nav()
                ->className()
                ->links(AccessDispatchService::getNavList())
                ->stacked()
                ->searchable(),
        ]);
    }

    /**
     * 左侧分类导航，用于筛选右侧列表
     */
    public function chart()
    {
        return amis()->Card()->className('w-full h-full')->body([
            amis()->Tabs()->tabsMode('line')->tabs([
                amis()->Tab()->title('进度')->icon('menu')->body([
                ]),
                amis()->Tab()->title('预警')->icon('menu')->body([
                ]),
                amis()->Tab()->title('分析')->icon('menu')->body([
                ]),
            ]),
        ]);
    }

    /**
     * 分发列表页面，展示机构条目及操作按钮
     */
    public function list()
    {
        $crud = $this->baseCRUD()
            ->id('dispatch-crud') // 供左侧导航和刷新使用的 CRUD 容器 ID
            ->data(['module_organization_alias' => basic_trans('basic.organization_name')])
            ->filterTogglable(false)
            ->headerToolbar([
                $this->createButton('drawer'),
                ...$this->baseHeaderToolBar(),
                // 当前分类说明，提示用户正在查看哪个分类下的分发
                amis()->Tpl()->tpl('<span class="text-secondary font-thin">${module_organization_alias}：</span><b>${organization_name || "全部"}</b>')->className('text-current')->align('right'),
            ])
            ->combineNum(0)
            ->autoFillHeight(true)
            ->columns([
                amis()->TableColumn('user_card', '用户/身份证号')
                    ->searchable(
                        amis()->FormControl()->body([
                            amis()->TextControl('user_name', '用户名')->placeholder('请输入查找的用户名')->clearable(),
                            amis()->TextControl('id_card', '身份证号')->placeholder('请输入查找的身份证号或后四位')->clearable(),
                        ])
                    )
                    ->set('type', 'tpl')
                    ->set('tpl', '${user.user_name}<h5 class="m-0 mt-1.5 text-secondary">${user.id_card}</h5>')
                    ->align('center')
                    ->width(100),

                amis()->TableColumn('user.avatar', '照片')
                    ->set('type', 'avatar')
                    ->set('src', '${user.avatar}')
                    ->set('size', 60)
                    ->set('static', true)
                    ->set('onError', 'return true;')
                    ->set('onEvent', [
                        'click' => [
                            'actions' => [
                                [
                                    'actionType' => 'drawer',
                                    'drawer' => [
                                        'title' => false,
                                        'actions' => [],
                                        'closeOnEsc' => true, // esc键关闭
                                        'closeOnOutside' => true, // 域外可关闭
                                        'showCloseButton' => false, // 显示关闭
                                        'body' => [
                                            amis()->Image()
                                                ->src('${user.avatar}')
                                                ->defaultImage(url(admin_config('admin.default_image')))
                                                ->width('100%')
                                                ->height('100%'),
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ]),

                amis()->TableColumn('user.user_type', '类型')
                    ->searchable(
                        amis()->SelectControl('user_type')->options(Enum::user_type())->checkAll()->multiple()->clearable(),
                    )
                    ->set('type', 'input-tag')
                    ->set('options', Enum::user_type())
                    ->set('multiple', true)
                    ->set('static', true),

                amis()->TableColumn('device.facility_id', basic_trans('basic.organization_name').'/设备信息')
                    ->searchable(amis()->FormControl()->body([
                        amis()->SelectControl('organization_id', '${module_organization_alias}')
                            ->options($this->service->getOrganizationAll())
                            ->autoFill(['organization_name' => '${label}'])
                            ->searchable()
                            ->clearable(),
                        amis()->HiddenControl('organization_name', '${module_organization_alias}'),
                        amis()->TreeSelectControl('facility_id', '设施主体')
                            ->source(admin_url('extension/basic/organization/${organization_id||0}/facility/options'))
                            ->searchable()
                            ->disabledOn('${!organization_id}')
                            ->onlyLeaf()
                            ->clearable(),
                        amis()->TextControl('device_name', '设备名称')->placeholder('请输入查找的设备名称')->clearable(),
                        amis()->SelectControl('device_id', '设备编号')
                            ->source(admin_url('extension/basic/organization/${organization_id||0}/facility/${facility_id||0}/device/access/brand/${device_brand||0}/options'))
                            ->options($this->service->getDeviceAll())
                            ->placeholder('请输入查找的设备编号')
                            ->clearValueOnSourceChange()
                            ->multiple(false)
                            ->searchable()
                            ->clearable(),
                    ]))
                    ->set('type', 'tpl')
                    ->set('tpl', '${device.rel.organization.organization_name}<h5 class="m-0 mt-1 text-secondary">设施：${device.rel.facility.level_name}</h5><h5 class="m-0 mt-1 text-secondary">名称：${device.device_name}</h5><h5 class="m-0 mt-1 text-secondary">编号：${device.device_sn}</h5>')
                    ->width(180),

                amis()->TableColumn('sort', '优先级')
                    ->sortable()
                    ->quickEdit(
                        amis()->NumberControl()->min(0)
                    ),

                amis()->TableColumn('state', '状态')
                    ->searchable(
                        amis()->SelectControl('state')->options(Enum::dispatch_state())->checkAll()->multiple()->clearable(),
                    )
                    ->type('status')
//                    ->set('type','mapping')
//                    ->set('map', ['*' => [
//                        'type' => 'status',
//                        'source' => Enum::dispatch_state()
//                    ]]),
                    ->map(array_column(Enum::dispatch_state(), 'icon', 'value'))
                    ->labelMap(array_column(Enum::dispatch_state(), 'label', 'value'))
                    ->set('align', 'center')
                    ->set('fixed', 'right'),

                amis()->TableColumn('updated_at', '更新时间')
                    ->type('datetime')
                    ->sortable()
                    ->width(100),

                // $this->rowActions('drawer')->fixed('right'),
                $this->rowActions([
                    $this->rowShowButton('drawer'),
                    $this->rowEditButton(true),
                    $this->rowDeleteButton(),
                    $this->rowPublishButton('下发'),
                ])
                    ->set('fixed', 'right')
                    ->set('width', 150),
            ]);

        return $this->baseList($crud);
    }

    /**
     * 分发表单页面，支持新增和编辑
     */
    public function form($isEdit = false): Form
    {
        return $this->baseForm()
            ->data(['organization_id' => '${organization_id}'])
            ->body([
                amis()->SelectControl('organization_id', basic_trans('basic.organization_name'))
                    ->options($this->service->getOrganizationAll())
                    ->value('${device.rel.organization_id}')
                    ->searchable()
                    ->clearable()
                    ->disabled($isEdit)
                    ->required(),
                amis()->TreeSelectControl('facility_id', '设施主体')
                    ->source(admin_url('extension/basic/organization/${organization_id||0}/facility/options'))
                    ->value('${device.rel.facility_id}')
                    ->disabledOn('${!organization_id}')
                    ->clearValueOnSourceChange()
                    ->onlyLeaf()
                    ->searchable()
                    ->clearable()
                    ->required(),
                amis()->TreeSelectControl('device_brand', '设备品牌')
                    ->source(admin_url('extension/basic/organization/device/access/brand/options'))
                    ->value('${device.device_brand}')
                    ->placeholder('请选择品牌')
                    ->disabledOn('${!facility_id}')
                    ->clearValueOnSourceChange()
                    ->searchable()
                    ->clearable(),
                amis()->SelectControl('device_id', '分发设备')
                    ->source(admin_url('extension/basic/organization/${organization_id||0}/facility/${facility_id||0}/device/access/brand/${device_brand||0}/options'))
                    ->options($this->service->getDeviceAll())
                    ->value('${device.id}')
                    ->placeholder('请选择设备')
                    ->disabledOn('${!facility_id}')
                    ->clearValueOnSourceChange()
                    ->showInvalidMatch()
                    ->multiple()
                    ->searchable()
                    ->clearable()
                    ->required(),
                amis()->RadiosControl('user_type', '用户类型')
                    ->options(Enum::user_type())
                    ->value('${user.user_type}')
                    ->disabledOn('${!organization_id}')
                    ->visibleOn('${!!organization_id}')
                    ->required()
                    ->static($isEdit),
                amis()->TreeSelectControl('grade_id', '年级')
                    ->source(admin_url('extension/basic/organization/${organization_id||0}/grade'))
                    ->disabledOn('${!organization_id}')
                    ->searchable()
                    ->onlyLeaf()
                    ->required(! $isEdit)
                    ->visibleOn('${ARRAYINCLUDES(["student", "patriarch"], user_type) && !!organization_id}'),
                amis()->SelectControl('classes_id', '班级')
                    ->source(admin_url('extension/basic/organization/${organization_id||0}/grade/${grade_id||0}/classes'))
                    ->disabledOn('${!grade_id}')
                    ->searchable()
                    ->clearable()
                    ->required()
                    ->visible(! $isEdit)
                    ->visibleOn('${ARRAYINCLUDES(["student", "patriarch"], user_type) && !!grade_id}'),
                amis()->CheckboxesControl('is_boarder', '类别')
                    ->options(Enum::board_type())
                    ->value('0,1')
                    ->visible(! $isEdit)
                    ->visibleOn('${(user_type === "student") && !!classes_id}'),
                amis()->TreeSelectControl('department_id', '部门')
                    ->source([
                        'url' => admin_url('extension/basic/worker/${organization_id}/department/data'),
                        'method' => 'get',
                        'sendOn' => '${!!ARRAYINCLUDES(["worker", "visitor"], user_type) && !!organization_id}', // 防止无效请求
                    ])
                    ->disabledOn('${!organization_id}')
                    ->searchable()
                    ->clearable()
                    ->required()
                    ->visible(! $isEdit)
                    ->visibleOn('${ARRAYINCLUDES(["worker"], user_type) && !!organization_id}'),
                amis()->SelectControl('access_user_id', '用户')
                    ->source(admin_url('extension/access/organization/${organization_id||0}/department/${department_id||0}/grade/${grade_id||0}/classes/${classes_id||0}/user/${user_type||0}/is_boarder/${is_boarder||"0,1"}/all'))
                    ->disabledOn('${(ARRAYINCLUDES(["student", "patriarch"], user_type) && !classes_id) || (ARRAYINCLUDES(["worker"], user_type) && !department_id) || (ARRAYINCLUDES(["visitor"], user_type) && !organization_id)}')
//                ->selectMode('table')
//                ->columns([
//                    ['name' => 'label', 'label' => '姓名'],
//                    ['name' => 'id_card', 'label' => '身份证号'],
//                ])
                    ->clearValueOnSourceChange()
                    ->searchable()
                    ->clearable()
                    ->checkAll()
                    ->multiple()
                    ->visible(! $isEdit)
                    ->visibleOn('${(ARRAYINCLUDES(["student", "patriarch"], user_type) && !!classes_id) || (ARRAYINCLUDES(["worker"], user_type) && !!department_id) || (ARRAYINCLUDES(["visitor"], user_type) && !!organization_id)}'),
                amis()->SelectControl('permission_id', '权限')
                    ->source([
                        'url' => admin_url('extension/access/organization/${organization_id||0}/permission/data'),
                        'method' => 'get',
                        'sendOn' => '${!!organization_id}', // 防止无效请求
                    ])
                    ->clearValueOnSourceChange()
                    ->searchable()
                    ->clearable()
                    ->checkAll()
                    ->multiple()
                    ->visibleOn('${organization_id && device_id && user_type}')
                    ->visible(! $isEdit)
                    ->required(),
                amis()->StaticExactControl('user.user_name', '用户姓名')->visible($isEdit),
                amis()->StaticExactControl('user.id_card', '身份证号')->visible($isEdit),
            ]);
    }

    /**
     * 编辑分发数据，编辑时需要将 metadata JSON 拆解成表单字段，否则无法回显
     */
    public function edit($id)
    {
        $this->isEdit = true;
        $data = $this->service->getEditData($id)->toArray();
        $data = $this->decodeMetadata($data);

        return $this->response()->success($data);
    }

    /**
     * 分发详情页面，展示分发所有字段信息
     */
    public function detail()
    {
        return $this->baseForm()->body([
            amis()->StaticExactControl('organization_name', module_organization_alias())->value('${device.rel.organization.organization_name}'),
            amis()->StaticExactControl('facility_name', '设施主体')->value('${device.rel.facility.level_name}'),
            amis()->StaticExactControl('device_brand', '设备品牌')->value('${device.device_brand}'),
            amis()->StaticExactControl('device_name', '设备名称')->value('${device.device_name}'),
            amis()->StaticExactControl('device_sn', '设备编号')->value('${device.device_sn}')->copyable(),
            amis()->TagControl('user_type', '用户类型')
                ->options(Enum::user_type())
                ->value('${user.user_type}')
                ->static(),
            amis()->TreeSelectControl('grade_id', '年级')
                ->source(admin_url('extension/basic/organization/${organization_id||0}/grade'))
                ->disabledOn('${!organization_id}')
                ->searchable()
                ->onlyLeaf()
                ->required()
                ->visibleOn('${(user_type === "student" || user_type === "patriarch") && !!organization_id}'),
            amis()->SelectControl('classes_id', '班级')
                ->source(admin_url('extension/basic/organization/${organization_id||0}/grade/${grade_id||0}/classes'))
                ->disabledOn('${!grade_id}')
                ->searchable()
                ->required()
                ->visible()
                ->visibleOn('${(user_type === "student" || user_type === "patriarch") && !!grade_id}'),
            amis()->StaticExactControl('user.user_name', '用户姓名'),
            amis()->StaticExactControl('user.id_card', '身份证号')->copyable(),
        ])
            ->static();
    }

    /**
     * 下发按钮
     */
    protected function rowPublishButton(string $title = ''): mixed
    {
        $dialog_title = $title.'至设备';
        $action = amis()->DialogAction()->dialog(
            amis()->Dialog()
                ->title($dialog_title)
                ->body([
                    amis()->Form()
                        ->wrapWithPanel(false)
                        ->api('put:/extension/access/dispatch/user/${id}/face/publish')
                        ->body([
                            amis()->HiddenControl('id'),
                            amis()->Page()->body('是否将 <b class="text-danger">${user.user_name}</b> 立即下发至设备 <b class="text-danger">${device.device_sn}</b> ?'),
                        ]),
                ])
                ->actions([
                    amis()->Button()->label('否，我再想想')->actionType('close'),
                    amis()->Button()->label('是，立即下发')->actionType('confirm')->primary(),
                ])
                ->size('xs')
        );
        $action->label($title)->level('warning')->icon('download')->block()->visible(admin_user()->administrator());

        return AdminPipeline::handle(AdminPipeline::PIPE_EDIT_ACTION, $action);
    }

    /**
     * 下发推送
     *
     * @return JsonResponse|JsonResource
     */
    public function userFacePublish()
    {
        $this->service->userFacePublish();

        return $this->response()->success(true, '下发成功');
    }

    public function barChart(): Panel
    {
        return amis()->Panel()->className('w-full')->body([
            amis()->Chart()->height(250)->config([
                'backgroundColor' => '',
                'title' => [
                    'text' => '任务汇总统计',
                    'subtext' => '统计图',
                ],
                'tooltip' => ['trigger' => 'axis'],
                'legend' => ['data' => ['成功', '失败']],
                'xAxis' => [
                    'type' => 'category',
                    'boundaryGap' => false,
                    'data' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
                ],
                'yAxis' => ['type' => 'value'],
                'grid' => ['right' => '1%', 'top' => 60, 'bottom' => 20],
                'series' => [
                    [
                        'name' => false,
                        'data' => [10, 2, 30, 4, 50, 16, 7],
                        'type' => 'line',
                        'areaStyle' => [],
                        'smooth' => true,
                        'symbol' => 'none',
                    ],
                    [
                        'name' => false,
                        'data' => [7, 16, 25, 34, 3, 22, 11],
                        'type' => 'line',
                        'areaStyle' => [],
                        'smooth' => true,
                        'symbol' => 'none',
                    ],
                ],
            ]),
        ])->id('pie-chart-panel')->set('animations', [
            'enter' => [
                'delay' => 0.1,
                'duration' => 0.5,
                'type' => 'zoomIn',
            ],
        ]);
    }
}
