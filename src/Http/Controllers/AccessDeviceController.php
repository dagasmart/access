<?php

namespace DagaSmart\Access\Http\Controllers;

use DagaSmart\Access\Services\AccessDeviceService;
use DagaSmart\Basic\Enums\Enum;
use DagaSmart\BizAdmin\Renderers\Form;
use DagaSmart\BizAdmin\Renderers\Page;
use DagaSmart\BizAdmin\Support\Cores\AdminPipeline;

/**
 * 基础-设备类
 *
 * @property AccessDeviceService $service
 */
class AccessDeviceController extends AdminController
{
    protected string $serviceName = AccessDeviceService::class;

    public function list(): Page
    {
        $crud = $this->baseCRUD()
            ->filterTogglable(false)
            ->headerToolbar([
                $this->createButton('dialog', 250),
                ...$this->baseHeaderToolBar(),
            ])
            ->autoGenerateFilter()
            ->affixHeader()
            ->columnsTogglable()
            ->footable(['expand' => 'first'])
            ->autoFillHeight(true)
            ->interval(10000)
            ->silentPolling()
            ->columns([
                amis()->TableColumn('id', 'ID')
                    ->sortable()
                    ->set('fixed', 'left'),
                amis()->TableColumn('device_name', '设备名称')->width(200),
                amis()->TableColumn('device_sn', '设备编号')
                    ->searchable([
                        'name' => 'device_sn',
                        'type' => 'input-text',
                        'placeholder' => '请输入设备编号',
                    ])
                    ->copyable()
                    ->width(150),
                amis()->TableColumn('rel.organization.organization_name', '机构单位')
                    ->searchable(
                        amis()->FormControl()->body([
                            amis()->SelectControl('organization_id', '机构单位')
                                ->options($this->service->getOrganizationAll())
                                ->placeholder('请选择机构单位')
                                ->searchable()
                                ->clearable(),
                            amis()->TreeSelectControl('facility_id', '设施主体')
                                ->source(admin_url('extension/access/organization/${organization_id||0}/facility/options'))
                                ->disabledOn('${!organization_id}')
                                ->placeholder('请选择设施主体')
                                ->onlyChildren()
                                ->onlyLeaf(false)
                                ->cascade()
                                ->resetValue()
                                ->multiple()
                                ->searchable(),
                        ])->className('w-72')
                    )
                    ->width(200),
                amis()->TableColumn('rel.facility.level_name', '设施主体')
                    ->width(150),
                amis()->TableColumn('device_pos', '安装位置')
                    ->searchable([
                        'name' => 'device_pos',
                        'type' => 'select',
                        'options' => Enum::DevicePos,
                    ])
                    ->set('type', 'select')
                    ->set('options', Enum::DevicePos)
                    ->set('static', true),
                amis()->TableColumn('online', '在线状态')
                    ->set('type', 'mapping')
                    ->set('map', ['*' => [
                        'type' => 'status',
                        'source' => [
                            ['label' => '已离线', 'icon' => 'fail'],
                            ['label' => '运行中', 'icon' => 'success'],
                        ],
                    ]]),
                amis()->TableColumn('state', '使用状态')
                    ->set('type', 'switch')
                    ->set('onText', '开启')
                    ->set('offText', '禁用'),
                amis()->TableColumn('sort', '排序'),
                amis()->TableColumn('updated_at', '更新时间')
                    ->type('datetime')
                    ->sortable()
                    ->width(150),
                $this->rowActions([
                    amis()->Operation()->label(admin_trans('admin.actions'))->buttons([
                        $this->rowShowButton(true, 250),
                        $this->rowSetAction('drawer', 'auto'),
                        $this->rowEditButton(true, 250),
                        $this->rowDeleteButton(),
                    ]),
                ])
                    ->set('align', 'center')
                    ->set('fixed', 'right')
                    ->set('width', 180),
            ]);

        return $this->baseList($crud);
    }

    public function form($isEdit = false): Form
    {
        return $this->baseForm()->body([
            amis()->Tabs()->tabsMode('line')->tabs([
                amis()->Tab()->title('单位主体')->icon('menu')->body([
                    amis()->SelectControl('organization_id', '机构单位')
                        ->options($this->service->getOrganizationAll())
                        ->value('${rel.organization_id}')
                        ->searchable()
                        ->clearable()
                        ->required(),
                    amis()->TreeSelectControl('facility_id', '设施主体')
                        ->source(admin_url('extension/basic/organization/${organization_id||0}/facility/options'))
                        ->options($this->service->options())
                        ->value('${rel.facility.id}')
                        ->disabledOn('${!organization_id}')
                        ->cascade()
                        ->onlyLeaf(true)
                        ->searchable()
                        ->clearable()
                        ->required(),
                ]),
                amis()->Tab()->title('设备信息')->icon('menu')->body([
                    amis()->TextControl('device_name', '设备名称')
                        ->placeholder('例:智能门禁机-进-1')
                        ->clearable()
                        ->required(),
                    amis()->TreeSelectControl('device_brand', '设备品牌')
                        ->options(Enum::brand('access'))
                        ->placeholder('请选择品牌')
                        ->clearable()
                        ->required(),
                    amis()->TextControl('device_model', '设备型号')
                        ->placeholder('设备型号，如ET293')
                        ->clearable()
                        ->required(),
                    amis()->InputGroupControl('device_sn', '设备编号')->body([
                        amis()->TextControl('device_sn', '设备编号')
                            ->placeholder('请填写设备编号，如sn')
                            ->clearable()
                            ->required()
                            ->onEvent([
                                'change' => [
                                    // ✅ 新增：防抖，避免输入过程中频繁请求
                                    'debounce' => 300,
                                    'actions' => [
                                        [
                                            'actionType' => 'setValue',
                                            'componentName' => 'device_sn',
                                            'args' => [
                                                'value' => '${device_sn | upperCase}',
                                            ],
                                        ],
                                    ],
                                ],
                            ]),
                        amis()->SelectControl('device_pos', '安装位置')
                            ->options(Enum::DevicePos)
                            ->placeholder('安装位置')
                            ->required(),
                    ])->required(),
                ]),
                amis()->Tab()->title('设备状态')->body([
                    amis()->NumberControl('sort', '排序')
                        ->min(0)
                        ->max(100)
                        ->size('xs')
                        ->value(10),
                    amis()->SwitchControl('state', '使用状态')
                        ->onText('开启')
                        ->offText('禁用')
                        ->value(true),
                    amis()->TextareaControl('device_desc', '设备描述')
                        ->clearable(),
                ]),
                amis()->Tab()->title('设备图片')->body([
                    amis()->ImageControl('images', false)
                        ->multiple(),
                ]),
            ]),
        ]);
    }

    public function detail(): Form
    {
        return $this->baseDetail()->body([
            amis()->Tabs()->tabsMode('line')->tabs([
                amis()->Tab()->title('单位主体')->icon('menu')->body([
                    amis()->StaticExactControl('id', 'ID')->visibleOn('${id}'),
                    amis()->TextControl('rel.organization.organization_name', '机构单位')
                        ->required()
                        ->static(),
                    amis()->TextControl('rel.facility.level_name', '选择主体')
                        ->required()
                        ->static(),
                    amis()->SelectControl('device_pos', '安装位置')
                        ->options(Enum::DevicePos)
                        ->placeholder('安装位置')
                        ->required(),
                ]),
                amis()->Tab()->title('设备信息')->icon('menu')->body([
                    amis()->TextControl('device_name', '设备名称')
                        ->clearable()
                        ->required(),
                    amis()->TreeSelectControl('device_brand', '设备品牌')
                        ->options(Enum::brand('access'))
                        ->placeholder('请选择品牌')
                        ->clearable()
                        ->required(),
                    amis()->TextControl('device_model', '设备型号')
                        ->placeholder('设备型号，如ET293')
                        ->clearable(),
                    amis()->TextControl('device_sn', '设备编号')
                        ->placeholder('请填写设备编号，如sn')
                        ->clearable()
                        ->required(),
                ]),
                amis()->Tab()->title('设备状态')->body([
                    amis()->TextareaControl('device_desc', '设备描述')
                        ->clearable(),
                    amis()->NumberControl('sort', '排序')
                        ->min(0)
                        ->max(100)
                        ->size('xs')
                        ->value(10),
                    amis()->TagControl('online', '设备状态')
                        ->options([
                            ['label' => '已离线', 'color' => 'fail', 'value' => 0],
                            ['label' => '运行中', 'color' => 'success', 'value' => 1],
                        ]),
                    amis()->SwitchControl('state', '使用状态')
                        ->onText('开启')
                        ->offText('禁用')
                        ->value(true)
                        ->disabled()
                        ->static(false),
                ]),
                amis()->Tab()->title('现场图片')->body([
                    amis()->ImageControl('images', false)
                        ->multiple(),
                ]),
            ]),
        ])->static();
    }

    public function options(): array
    {
        return $this->service->options();
    }

    public function deviceAll()
    {
        return $this->service->deviceAll();
    }

    protected function rowSetAction(bool|string $dialog = false, string $dialogSize = 'md', string $title = '')
    {
        $title = $title ?: '设置';
        $action = amis()->LinkAction()->link($this->getEditPath());

        if ($dialog) {
            $form = $this
                ->setForm()
                ->api($this->getUpdatePath())
                ->redirect('');

            if ($dialog === 'drawer') {
                $action = amis()->DrawerAction()->drawer(
                    amis()->Drawer()->closeOnEsc()->closeOnOutside()->title('【<b class=text-danger>${device_name}</b>】'.$title)->body($form)->size($dialogSize)
                );
            } else {
                $action = amis()->DialogAction()->dialog(
                    amis()->Dialog()->title($title)->body($form)->size($dialogSize)
                );
            }
        }

        $action->label($title)->level('link');

        $action->visible(admin_can('set')); // 权限方法 admin_can('set')

        return AdminPipeline::handle(AdminPipeline::PIPE_EDIT_ACTION, $action);
    }

    private function setForm(): Form
    {
        return $this->baseForm()->body([
            amis()->Alert()
                ->showIcon()
                ->showCloseButton()
                ->style([
                    'padding' => '0.5rem',
                    'borderStyle' => 'dashed',
                ])
                ->body('提示：请确保网络环境可以正常访问'),
            amis()->Tabs()->tabsMode('line')->tabs([
                // 操作权限
                amis()->Tab()->title('基本信息')->icon('menu')->body([
                    amis()->StaticExactControl()
                        ->label('ID')
                        ->value('${id}'),
                    amis()->StaticExactControl()
                        ->label('机构单位')
                        ->value('${rel.school.school_name|raw}')
                        ->static(),
                    amis()->StaticExactControl()->label('设施主体')->value('${rel.facility.level_name|raw}'),
                    amis()->StaticExactControl()->label('设备名称')->value('${device_name}'),
                    amis()->StaticExactControl()->label('设备编码')->value('${device_sn}'),
                    amis()->StaticExactControl()->label('设备描述')->value('${device_desc}'),
                    amis()->StaticExactControl()->label('排序')->value('${sort}'),
                    amis()->SwitchControl()
                        ->name('state')
                        ->label('状态')
                        ->onText('开启')
                        ->offText('禁用')
                        ->disabled(),
                ]),
                // 数据权限
                amis()->Tab()->title('数据权限')->icon('menu')->body([
                    amis()->CheckboxesControl('auth_data', '可授权数据')
                        ->source('system/admin_permissions/1000/data/option?route=')
                        ->mode('normal')
                        ->defaultCheckAll(true)
                        ->checkAll()
                        ->inline(false)
                        ->joinValues()
                        ->columnsCount(array_merge([1], array_fill(0, 300, 2)))
                        ->labelClassName(['w-28' => true])
                        ->options(),

                ]),
            ]),

        ]);
    }
}
