<?php namespace Phpcmf\Model\Product;

/**
 * 产品规格（SKU）子表模型 —— 绿区自建，非 CMS 内容模块
 *
 * 物理表：dr_zy_product_sku（框架 DBPrefix=dr_ + 业务表名 zy_product_sku）
 * 调用方式：\Phpcmf\Service::M('product_sku', 'product')->方法()
 *
 * 约定：
 * - 一个产品（dr_1_product.id）可挂多条规格，spec 为包装规格（如 25kg/1桶）
 * - 联合唯一 (product_id, spec)，重复规格由数据库拦截
 * - 计价优先级：有规格行取 sku.price，无规格行取 product.price
 */

class Product_sku extends \Phpcmf\Model {

    /** 业务表名（框架自动加 DBPrefix，实际查 dr_zy_product_sku） */
    protected $skuTable = 'zy_product_sku';

    /**
     * 取表查询构造器
     */
    protected function table_obj() {
        return $this->db->table($this->skuTable);
    }

    /**
     * 按产品 ID 取全部规格（按 sort 升序）
     */
    public function get_by_product($productId, $onlyEnabled = false) {
        $productId = (int) $productId;
        if ($productId <= 0) {
            return [];
        }
        $builder = $this->table_obj()->where('product_id', $productId)->orderBy('sort', 'asc');
        return $builder->get()->getResultArray();
    }

    /**
     * 取单个规格
     */
    public function get_one($id) {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }
        return $this->table_obj()->where('id', $id)->get()->getRowArray();
    }

    /**
     * 新增规格；重复规格（product_id + spec）由数据库唯一索引拦截
     * 返回 ['code'=>1/0, 'msg'=>..., 'id'=>...]
     */
    public function add($productId, $spec, $price, $sort = 0) {
        $data = [
            'product_id' => (int) $productId,
            'spec'       => trim((string) $spec),
            'price'      => (float) $price,
            'sort'       => (int) $sort,
        ];
        if ($data['product_id'] <= 0 || $data['spec'] === '') {
            return dr_return_data(0, '产品ID与规格名称不能为空');
        }
        try {
            $this->table_obj()->insert($data);
            return dr_return_data(1, 'ok', ['id' => $this->db->insertID()]);
        } catch (\Throwable $e) {
            // V-14：异常细节只写日志，不外泄给调用方/页面
            log_message('error', 'Product_sku 新增失败 product='.$data['product_id'].' : '.$e->getMessage());
            return dr_return_data(0, '规格新增失败（可能重复）');
        }
    }

    /**
     * 更新规格
     */
    public function edit($id, $data) {
        $id = (int) $id;
        if ($id <= 0) {
            return dr_return_data(0, '规格ID无效');
        }
        $allow = ['spec', 'price', 'sort', 'product_id'];
        $update = [];
        foreach ($allow as $k) {
            if (array_key_exists($k, $data)) {
                $update[$k] = $data[$k];
            }
        }
        if (!$update) {
            return dr_return_data(0, '无可更新字段');
        }
        try {
            $this->table_obj()->where('id', $id)->update($update);
            return dr_return_data(1, 'ok');
        } catch (\Throwable $e) {
            log_message('error', 'Product_sku 更新失败 id='.$id.' : '.$e->getMessage());
            return dr_return_data(0, '规格更新失败（可能重复）');
        }
    }

    /**
     * 删除单个规格
     */
    public function delete($id = 0, $where = '') {
        $id = (int) $id;
        if ($id <= 0) {
            return dr_return_data(0, '规格ID无效');
        }
        $this->table_obj()->where('id', $id)->delete();
        return dr_return_data(1, 'ok');
    }

    /**
     * 按产品 ID 删除全部规格（导入重跑时先清后插）
     */
    public function delete_by_product($productId) {
        $productId = (int) $productId;
        if ($productId <= 0) {
            return dr_return_data(0, '产品ID无效');
        }
        $this->table_obj()->where('product_id', $productId)->delete();
        return dr_return_data(1, 'ok');
    }

    /**
     * 从主表 sku_specs JSON 同步到子表（先清后插，事务）
     *
     * $skuSpecs：JSON 字符串或已解析数组，格式 {"行号":{"1":"规格","2":"售价"}}
     * 幂等：同一产品重复调用结果一致；规格名查重（应用层，配合唯一索引兜底）
     * 返回 ['code'=>1/0, 'msg'=>..., 'data'=>['inserted'=>N, 'duplicates'=>[]]]
     */
    public function sync_from_ftable($productId, $skuSpecs) {
        $productId = (int) $productId;
        if ($productId <= 0) {
            return dr_return_data(0, '产品ID无效');
        }
        if (is_string($skuSpecs)) {
            $rows = dr_string2array($skuSpecs);
        } elseif (is_array($skuSpecs)) {
            $rows = $skuSpecs;
        } else {
            $rows = [];
        }
        // 归一化：提取 spec/price；规格名查重、空行过滤
        $list = [];
        $duplicates = [];
        $sort = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $spec = trim((string) ($row[1] ?? $row['spec'] ?? ''));
            $price = round((float) ($row[2] ?? $row['price'] ?? 0), 2);
            if ($spec === '') {
                continue;
            }
            // spec 列为 varchar(64)：超长直接截断，避免插入异常打断整次保存
            $spec = mb_substr($spec, 0, 64);
            if (isset($list[$spec])) {
                $duplicates[] = $spec;
                continue;
            }
            $list[$spec] = [
                'product_id' => $productId,
                'spec'       => $spec,
                'price'      => $price,
                'sort'       => $sort++,
            ];
        }
        // 事务：先清后插，失败整体回滚
        // V-14：钩子链路中插入抛异常不得穿透打断内容保存，统一捕获并回滚
        $this->db->transStart();
        try {
            $this->delete_by_product($productId);
            foreach ($list as $item) {
                $res = $this->table_obj()->insert($item);
                if ($res === false) {
                    throw new \RuntimeException('规格插入返回 false');
                }
            }
            $this->db->transComplete();
        } catch (\Throwable $e) {
            if (method_exists($this->db, 'transRollback')) {
                $this->db->transRollback();
            } elseif (method_exists($this->db, 'trans_rollback')) {
                $this->db->trans_rollback();
            }
            log_message('error', 'Product_sku 同步异常 product='.$productId.' : '.$e->getMessage());
            return dr_return_data(0, '规格同步失败（事务已回滚）');
        }
        if ($this->db->transStatus() === false) {
            return dr_return_data(0, '规格同步失败（事务已回滚）');
        }
        return dr_return_data(1, 'ok', ['inserted' => count($list), 'duplicates' => $duplicates]);
    }

    /**
     * 取产品计价：有规格行返回规格价数组，否则返回产品默认价
     * 返回 ['mode'=>'sku'|'product', 'price'=>float, 'skus'=>array]
     */
    public function get_price($productRow) {
        $productId = (int) ($productRow['id'] ?? 0);
        $skus = $this->get_by_product($productId);
        if ($skus) {
            return [
                'mode'  => 'sku',
                'price' => (float) $skus[0]['price'],
                'skus'  => $skus,
            ];
        }
        return [
            'mode'  => 'product',
            'price' => (float) ($productRow['price'] ?? 0),
            'skus'  => [],
        ];
    }
}
