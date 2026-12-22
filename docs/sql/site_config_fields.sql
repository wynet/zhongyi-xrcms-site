-- 站点固定配置自定义字段（迅睿原生：后台「网站信息」→ 自定义参数区）
-- 字段值存 dr_site.setting.param，前台模板用 {dr_site_value('字段名')} 读取
-- 上线导入本文件后，在后台「网站信息」填写公司全称/电话/工作时间/地址/ICP备案号

-- 注意：ismain 必须为 1，否则后台「网站信息」保存时只取 $save[1]，自定义字段不会写入 param
INSERT INTO `dr_field`
(`name`,`fieldname`,`fieldtype`,`relatedid`,`relatedname`,`isedit`,`ismain`,`issystem`,`ismember`,`issearch`,`disabled`,`setting`,`displayorder`)
VALUES
('公司全称','company','Text',1,'site',1,1,0,0,0,0,'{"option":{"width":400,"fieldtype":"VARCHAR","fieldlength":"255","placeholder":"如：深圳市中亿泰昌科技有限公司"},"validate":{"xss":1,"required":0}}',1),
('全国服务热线','phone','Text',1,'site',1,1,0,0,0,0,'{"option":{"width":400,"fieldtype":"VARCHAR","fieldlength":"255","placeholder":"如：0755-84067419"},"validate":{"xss":1,"required":0}}',2),
('上班时间','worktime','Text',1,'site',1,1,0,0,0,0,'{"option":{"width":400,"fieldtype":"VARCHAR","fieldlength":"255","placeholder":"如：9:00–19:00"},"validate":{"xss":1,"required":0}}',3),
('详细地址','addr','Text',1,'site',1,1,0,0,0,0,'{"option":{"width":400,"fieldtype":"VARCHAR","fieldlength":"255","placeholder":"如：深圳市龙岗区…"},"validate":{"xss":1,"required":0}}',4),
('简短地址','addr_short','Text',1,'site',1,1,0,0,0,0,'{"option":{"width":400,"fieldtype":"VARCHAR","fieldlength":"255","placeholder":"如：广东省深圳市"},"validate":{"xss":1,"required":0}}',5),
('联系邮箱','email','Text',1,'site',1,1,0,0,0,0,'{"option":{"width":400,"fieldtype":"VARCHAR","fieldlength":"255","placeholder":"待客户提供"},"validate":{"xss":1,"required":0}}',6),
('传真','fax','Text',1,'site',1,1,0,0,0,0,'{"option":{"width":400,"fieldtype":"VARCHAR","fieldlength":"255","placeholder":"待客户提供"},"validate":{"xss":1,"required":0}}',7);
