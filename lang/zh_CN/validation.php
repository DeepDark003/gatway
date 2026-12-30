<?php

// Simplified Chinese validation messages for the merchant portal.
// Rules not listed here fall back to English.

return [

    'accepted' => '必须勾选 :attribute。',
    'after' => ':attribute 必须是 :date 之后的日期。',
    'after_or_equal' => ':attribute 必须是 :date 或之后的日期。',
    'alpha_dash' => ':attribute 只能包含字母、数字、短横线和下划线。',
    'array' => ':attribute 必须是数组。',
    'before' => ':attribute 必须是 :date 之前的日期。',
    'between' => [
        'numeric' => ':attribute 必须在 :min 到 :max 之间。',
        'string' => ':attribute 必须在 :min 到 :max 个字符之间。',
    ],
    'boolean' => ':attribute 必须为是或否。',
    'confirmed' => ':attribute 两次输入不一致。',
    'current_password' => '密码不正确。',
    'date' => ':attribute 不是有效的日期。',
    'decimal' => ':attribute 必须有 :decimal 位小数。',
    'different' => ':attribute 必须与 :other 不同。',
    'digits' => ':attribute 必须是 :digits 位数字。',
    'digits_between' => ':attribute 必须是 :min 到 :max 位数字。',
    'email' => ':attribute 必须是有效的邮箱地址。',
    'enum' => '所选的 :attribute 无效。',
    'exists' => '所选的 :attribute 无效。',
    'gt' => [
        'numeric' => ':attribute 必须大于 :value。',
        'string' => ':attribute 必须多于 :value 个字符。',
    ],
    'gte' => [
        'numeric' => ':attribute 必须大于或等于 :value。',
    ],
    'in' => '所选的 :attribute 无效。',
    'integer' => ':attribute 必须是整数。',
    'lt' => [
        'numeric' => ':attribute 必须小于 :value。',
    ],
    'max' => [
        'numeric' => ':attribute 不能大于 :max。',
        'string' => ':attribute 不能超过 :max 个字符。',
        'file' => ':attribute 不能大于 :max KB。',
    ],
    'min' => [
        'numeric' => ':attribute 不能小于 :min。',
        'string' => ':attribute 至少需要 :min 个字符。',
        'file' => ':attribute 不能小于 :min KB。',
    ],
    'numeric' => ':attribute 必须是数字。',
    'password' => [
        'letters' => ':attribute 必须至少包含一个字母。',
        'mixed' => ':attribute 必须至少包含一个大写字母和一个小写字母。',
        'numbers' => ':attribute 必须至少包含一个数字。',
        'symbols' => ':attribute 必须至少包含一个符号。',
        'uncompromised' => '该 :attribute 已出现在数据泄露中，请换一个 :attribute。',
    ],
    'regex' => ':attribute 格式不正确。',
    'required' => ':attribute 不能为空。',
    'starts_with' => ':attribute 必须以下列之一开头：:values。',
    'string' => ':attribute 必须是文本。',
    'url' => ':attribute 必须是有效的 URL。',

    'custom' => [],

    'attributes' => [
        'username' => '用户名',
        'password' => '密码',
        'current_password' => '当前密码',
        'password_confirmation' => '确认密码',
        'amount' => '金额',
        'method' => '方式',
        'account_number' => '手机号码',
        'account_name' => '账户名称',
        'note' => '备注',
        'confirm' => '确认',
        'title' => '标题',
        'description' => '描述',
        'expires_at' => '有效期',
        'q' => '搜索',
        'status' => '状态',
        'from' => '开始日期',
        'to' => '结束日期',
        'callback_url' => '回调 URL',
        'cb_event' => '事件',
        'cb_amount' => '金额',
        'cb_order_id' => '订单号',
        'cb_url' => '回调 URL',
        'api_key' => 'API 密钥',
        'api_secret' => 'API 秘钥',
        'sig_timestamp' => 'X-Timestamp',
        'sig_method' => '方式',
        'sig_uri' => '请求 URI',
        'sig_body' => '请求体',
        'sig_signature' => 'X-Signature',
    ],

];
