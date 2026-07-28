<?php
/**
 * Funções para gerenciar métodos de pagamento
 */

class MetodosPagamento {
    private $db;
    
    public function __construct($db) {
        $this->db = $db;
    }
    
    /**
     * Busca todos os métodos de pagamento ativos
     */
    public function getAll($apenasAtivos = true) {
        $sql = "SELECT * FROM metodos_pagamento";
        if ($apenasAtivos) {
            $sql .= " WHERE ativo = 1";
        }
        $sql .= " ORDER BY ordem ASC, nome ASC";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Busca um método específico pelo ID
     */
    public function getById($id) {
        $stmt = $this->db->prepare("SELECT * FROM metodos_pagamento WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    /**
     * Busca método pelo nome
     */
    public function getByNome($nome) {
        $stmt = $this->db->prepare("SELECT * FROM metodos_pagamento WHERE nome = ?");
        $stmt->execute([$nome]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    /**
     * Adiciona novo método de pagamento
     */
    public function add($nome, $icone = 'credit-card', $ordem = 0) {
        $stmt = $this->db->prepare("
            INSERT INTO metodos_pagamento (nome, icone, ordem, created_at) 
            VALUES (?, ?, ?, NOW())
        ");
        return $stmt->execute([$nome, $icone, $ordem]);
    }
    
    /**
     * Atualiza método de pagamento
     */
    public function update($id, $nome, $icone, $ativo, $ordem) {
        $stmt = $this->db->prepare("
            UPDATE metodos_pagamento 
            SET nome = ?, icone = ?, ativo = ?, ordem = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        return $stmt->execute([$nome, $icone, $ativo, $ordem, $id]);
    }
    
    /**
     * Remove método de pagamento (soft delete)
     */
    public function delete($id) {
        $stmt = $this->db->prepare("DELETE FROM metodos_pagamento WHERE id = ?");
        return $stmt->execute([$id]);
    }
    
    /**
     * Alterna status ativo/inativo
     */
    public function toggleStatus($id) {
        $stmt = $this->db->prepare("
            UPDATE metodos_pagamento 
            SET ativo = NOT ativo, updated_at = NOW() 
            WHERE id = ?
        ");
        return $stmt->execute([$id]);
    }
    
    /**
     * Retorna ícone do FontAwesome para o método
     */
    public static function getIcone($icone) {
        $icones = [
            'credit-card' => 'fa-credit-card',
            'qrcode' => 'fa-qrcode',
            'barcode' => 'fa-barcode',
            'money-bill' => 'fa-money-bill',
            'exchange-alt' => 'fa-exchange-alt',
            'handshake' => 'fa-handshake',
            'receipt' => 'fa-receipt',
            'bank' => 'fa-university',
            'wallet' => 'fa-wallet',
            'piggy-bank' => 'fa-piggy-bank'
        ];
        return $icones[$icone] ?? 'fa-credit-card';
    }
    
    /**
     * Opções para select HTML
     */
    public function getSelectOptions($selectedId = null) {
        $metodos = $this->getAll(true);
        $html = '';
        foreach ($metodos as $m) {
            $selected = ($selectedId == $m['id']) ? 'selected' : '';
            $icone = self::getIcone($m['icone']);
            $html .= "<option value='{$m['id']}' {$selected}>";
            $html .= "<i class='fas {$icone}'></i> {$m['nome']}";
            $html .= "</option>";
        }
        return $html;
    }
}
?>