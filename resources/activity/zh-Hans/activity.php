<?php

return [
    'server' => [
        'automation' => [
            'create' => '创建了规则 :name',
            'update' => '修改了规则 :name',
            'delete' => '删除了规则 :name',
            'on' => '启用了规则 :name',
            'off' => '停用了规则 :name',
            'run' => '手动运行了规则 :name',
            'skip' => '跳过了规则 :name 的下一次运行',
            'unskip' => '撤销了对规则 :name 某次运行的跳过',
            'cancel' => '在运行中停止了规则 :name',
            'export' => '将规则保存为文件：:count',
            'import' => '导入了规则：:count',
            'pause' => '将规则 :name 暂停至 :until',
            'copy' => '从其他服务器复制了规则 :name',
            'rest' => '因 :minutes 分钟无人使用而停止（:name）',
            'stay' => '保持服务器开启的小时数：:count',
            'unstay' => '不再保持服务器开启',
        ],
    ],
];
