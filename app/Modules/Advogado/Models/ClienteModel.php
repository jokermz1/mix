<?php
declare(strict_types=1);

namespace Modules\Advogado\Models;

use Core\Models\Model;

/**
 * Model de Clientes
 * Gerencia todas as operações com clientes no banco de dados
 */
class ClienteModel extends Model
{
    protected string $table = 'clientes';

    /**
     * Busca clientes por escritório com filtro de busca
     */
    public function buscarPorEscritorio(int $escritorio_id, string $search = ''): array
    {
        if (!empty($search)) {
            $stmt = $this->db->prepare("
                SELECT * FROM {$this->table} 
                WHERE escritorio_id = ? AND (nome LIKE ? OR cpf_cnpj LIKE ? OR email LIKE ?) 
                ORDER BY nome
            ");
            $stmt->execute([$escritorio_id, "%{$search}%", "%{$search}%", "%{$search}%"]);
        } else {
            $stmt = $this->db->prepare("
                SELECT * FROM {$this->table} 
                WHERE escritorio_id = ? 
                ORDER BY nome
            ");
            $stmt->execute([$escritorio_id]);
        }

        return $stmt->fetchAll();
    }

    /**
     * Busca um cliente específico por ID e escritório
     */
    public function buscarPorId(int $id, int $escritorio_id): ?array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM {$this->table} 
            WHERE id = ? AND escritorio_id = ?
        ");
        $stmt->execute([$id, $escritorio_id]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Cria um novo cliente
     */
    public function criar(int $escritorio_id, array $data): bool
    {
        $sql = "INSERT INTO {$this->table} (
            escritorio_id, nome, telefone, celular, nascimento, tipo_pessoa,
            cpf_cnpj, rg, nit_pis, senha_gov, foto, email,
            cep, endereco, numero, complemento, bairro, cidade,
            estado, profissao, nacionalidade, estado_civil,
            nome_pai, nome_mae, indicador_por, visto_por,
            resumo_fatos, observacoes
        ) VALUES (
            :escritorio_id, :nome, :telefone, :celular, :nascimento, :tipo_pessoa,
            :cpf_cnpj, :rg, :nit_pis, :senha_gov, :foto, :email,
            :cep, :endereco, :numero, :complemento, :bairro, :cidade,
            :estado, :profissao, :nacionalidade, :estado_civil,
            :nome_pai, :nome_mae, :indicador_por, :visto_por,
            :resumo_fatos, :observacoes
        )";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':escritorio_id' => $escritorio_id,
            ':nome' => $data['nome'] ?? '',
            ':telefone' => $data['telefone'] ?? null,
            ':celular' => $data['celular'] ?? null,
            ':nascimento' => $data['nascimento'] ?? null,
            ':tipo_pessoa' => $data['tipo_pessoa'] ?? 'fisica',
            ':cpf_cnpj' => !empty($data['cpf_cnpj']) ? $data['cpf_cnpj'] : null,
            ':rg' => $data['rg'] ?? null,
            ':nit_pis' => $data['nit_pis'] ?? null,
            ':senha_gov' => $data['senha_gov'] ?? null,
            ':foto' => $data['foto'] ?? null,
            ':email' => $data['email'] ?? null,
            ':cep' => $data['cep'] ?? null,
            ':endereco' => $data['endereco'] ?? null,
            ':numero' => $data['numero'] ?? null,
            ':complemento' => $data['complemento'] ?? null,
            ':bairro' => $data['bairro'] ?? null,
            ':cidade' => $data['cidade'] ?? null,
            ':estado' => $data['estado'] ?? null,
            ':profissao' => $data['profissao'] ?? null,
            ':nacionalidade' => $data['nacionalidade'] ?? null,
            ':estado_civil' => $data['estado_civil'] ?? null,
            ':nome_pai' => $data['nome_pai'] ?? null,
            ':nome_mae' => $data['nome_mae'] ?? null,
            ':indicador_por' => $data['indicador_por'] ?? null,
            ':visto_por' => $data['visto_por'] ?? null,
            ':resumo_fatos' => $data['resumo_fatos'] ?? null,
            ':observacoes' => $data['observacoes'] ?? null
        ]);
    }

    /**
     * Atualiza um cliente existente
     */
    public function atualizar(int $id, int $escritorio_id, array $data): bool
    {
        $sql = "UPDATE {$this->table} SET 
            nome = :nome,
            telefone = :telefone,
            celular = :celular,
            nascimento = :nascimento,
            tipo_pessoa = :tipo_pessoa,
            cpf_cnpj = :cpf_cnpj,
            rg = :rg,
            nit_pis = :nit_pis,
            senha_gov = :senha_gov,
            foto = :foto,
            email = :email,
            cep = :cep,
            endereco = :endereco,
            numero = :numero,
            complemento = :complemento,
            bairro = :bairro,
            cidade = :cidade,
            estado = :estado,
            profissao = :profissao,
            nacionalidade = :nacionalidade,
            estado_civil = :estado_civil,
            nome_pai = :nome_pai,
            nome_mae = :nome_mae,
            indicador_por = :indicador_por,
            visto_por = :visto_por,
            resumo_fatos = :resumo_fatos,
            observacoes = :observacoes
            WHERE id = :id AND escritorio_id = :escritorio_id";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':nome' => $data['nome'] ?? '',
            ':telefone' => $data['telefone'] ?? null,
            ':celular' => $data['celular'] ?? null,
            ':nascimento' => $data['nascimento'] ?? null,
            ':tipo_pessoa' => $data['tipo_pessoa'] ?? 'fisica',
            ':cpf_cnpj' => !empty($data['cpf_cnpj']) ? $data['cpf_cnpj'] : null,
            ':rg' => $data['rg'] ?? null,
            ':nit_pis' => $data['nit_pis'] ?? null,
            ':senha_gov' => $data['senha_gov'] ?? null,
            ':foto' => $data['foto'] ?? null,
            ':email' => $data['email'] ?? null,
            ':cep' => $data['cep'] ?? null,
            ':endereco' => $data['endereco'] ?? null,
            ':numero' => $data['numero'] ?? null,
            ':complemento' => $data['complemento'] ?? null,
            ':bairro' => $data['bairro'] ?? null,
            ':cidade' => $data['cidade'] ?? null,
            ':estado' => $data['estado'] ?? null,
            ':profissao' => $data['profissao'] ?? null,
            ':nacionalidade' => $data['nacionalidade'] ?? null,
            ':estado_civil' => $data['estado_civil'] ?? null,
            ':nome_pai' => $data['nome_pai'] ?? null,
            ':nome_mae' => $data['nome_mae'] ?? null,
            ':indicador_por' => $data['indicador_por'] ?? null,
            ':visto_por' => $data['visto_por'] ?? null,
            ':resumo_fatos' => $data['resumo_fatos'] ?? null,
            ':observacoes' => $data['observacoes'] ?? null,
            ':id' => $id,
            ':escritorio_id' => $escritorio_id
        ]);
    }

    /**
     * Deleta um cliente
     */
    public function deletar(int $id, int $escritorio_id): bool
    {
        $stmt = $this->db->prepare("
            DELETE FROM {$this->table} 
            WHERE id = ? AND escritorio_id = ?
        ");
        return $stmt->execute([$id, $escritorio_id]);
    }

    /**
     * Conta total de clientes por escritório
     */
    public function contarPorEscritorio(int $escritorio_id): int
    {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) as total FROM {$this->table} 
            WHERE escritorio_id = ?
        ");
        $stmt->execute([$escritorio_id]);
        return (int) $stmt->fetchColumn();
    }
}
