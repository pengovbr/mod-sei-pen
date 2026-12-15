<?php
/**
 * Atualiza os textos dos andamentos de processo aberto e sincronizado (múltiplos órgãos)
 * já cadastrados em instalações existentes.
 *
 * Uso (linha de comando):
 *   php atualizar_andamentos_multiplos_orgaos_pen.php            -> simulação (não grava nada)
 *   php atualizar_andamentos_multiplos_orgaos_pen.php --executar -> grava as alterações
 *
 * O que faz:
 *   1. Atualiza tarefa.nome das tarefas de múltiplos órgãos para os novos textos (idempotente).
 *      Os andamentos antigos referenciam a tarefa, então passam a exibir o novo texto.
 *   2. Lista os andamentos antigos das tarefas que dependem do atributo UNIDADE e não o possuem.
 *      Esse atributo não é gravado automaticamente: o nome da unidade só existe no barramento.
 */

$dirSeiWeb = !defined("DIR_SEI_WEB") ? getenv("DIR_SEI_WEB") ?: __DIR__."/../../web" : DIR_SEI_WEB;
require_once $dirSeiWeb . '/SEI.php';

if ($argv && $argv[0] && realpath($argv[0]) === __FILE__) {
    $bolExecutar = in_array('--executar', $argv, true);

    $fnPrint = function ($strMensagem) {
        echo $strMensagem . PHP_EOL;
    };

    $arrTextos = [
        'PEN_ENVIO_MULTIPLOS_ORGAOS' => 'O processo foi enviado aberto para a unidade @UNIDADE@',
        'PEN_RECEBIMENTO_MULTIPLOS_ORGAOS' => 'O processo recebido aberto da unidade @UNIDADE@',
        'PEN_PEDIDO_SINC_MANUAL_MULTIPLOS_ORGAOS' => 'O pedido de sincronização foi enviado para a unidade @UNIDADE@',
        'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS' => 'O pedido de sincronização automático, decorrente da devolução do processo, foi enviado para a unidade @UNIDADE@',
        'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_RECEBIDO' => 'O pedido de sincronização da unidade @UNIDADE@ foi recebido',
        'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_SUCESSO' => 'O pedido de sincronização da unidade @UNIDADE@ foi realizado',
        'PEN_PEDIDO_AUTO_ENVIO_MULTIPLOS_ORGAOS' => 'O pedido de envio automático do processo, para a unidade @UNIDADE@, foi realizado',
        'PEN_ENVIO_MULTIPLOS_ORGAOS_REMETENTE' => 'O processo foi enviado aberto, de forma automática, para a unidade @UNIDADE@',
    ];

    // Tarefas cujo andamento depende do atributo UNIDADE (gravado só pelas versões novas do código)
    $arrTarefasSemUnidade = [
        'PEN_ENVIO_MULTIPLOS_ORGAOS',
        'PEN_RECEBIMENTO_MULTIPLOS_ORGAOS',
        'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_RECEBIDO',
        'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_SUCESSO',
        'PEN_PEDIDO_AUTO_ENVIO_MULTIPLOS_ORGAOS',
    ];

    $fnPrint($bolExecutar ? 'MODO: EXECUÇÃO (gravando alterações)' : 'MODO: SIMULAÇÃO (nada será gravado; use --executar)');

    try {
        SessaoSEI::getInstance(false);
        $objBD = new TarefaBD(BancoSEI::getInstance());

        $fnPrint('1) Textos das tarefas:');
        foreach ($arrTextos as $strIdTarefaModulo => $strNovoNome) {
            $objTarefaDTO = new TarefaDTO();
            $objTarefaDTO->retNumIdTarefa();
            $objTarefaDTO->retStrNome();
            $objTarefaDTO->setStrIdTarefaModulo($strIdTarefaModulo);
            $objTarefaDTO = $objBD->consultar($objTarefaDTO);

            if ($objTarefaDTO === null) {
                $fnPrint("   [ausente] $strIdTarefaModulo (tarefa não cadastrada nesta base)");
                continue;
            }
            if ($objTarefaDTO->getStrNome() === $strNovoNome) {
                $fnPrint("   [ok] $strIdTarefaModulo");
                continue;
            }

            $fnPrint("   [atualizar] $strIdTarefaModulo");
            if ($bolExecutar) {
                $objAlterarDTO = new TarefaDTO();
                $objAlterarDTO->setNumIdTarefa($objTarefaDTO->getNumIdTarefa());
                $objAlterarDTO->setStrNome($strNovoNome);
                $objBD->alterar($objAlterarDTO);
            }
        }

        $fnPrint('2) Andamentos antigos sem atributo UNIDADE (não alterados por este script):');
        $strIds = "'" . implode("','", $arrTarefasSemUnidade) . "'";
        $sql = "select t.id_tarefa_modulo, count(*) as qtd
                  from atividade a
                  join tarefa t on t.id_tarefa = a.id_tarefa
                 where t.id_tarefa_modulo in ($strIds)
                   and not exists (select 1 from atributo_andamento aa
                                    where aa.id_atividade = a.id_atividade and aa.nome = 'UNIDADE')
                 group by t.id_tarefa_modulo";
        $arrRegistros = BancoSEI::getInstance()->consultarSql($sql);
        if (empty($arrRegistros)) {
            $fnPrint('   nenhum andamento nessa situação');
        }
        foreach ($arrRegistros as $arrRegistro) {
            $fnPrint('   ' . $arrRegistro['id_tarefa_modulo'] . ': ' . $arrRegistro['qtd'] . ' andamento(s)');
        }

        if (!$bolExecutar) {
            $fnPrint('Simulação concluída. Rode com --executar para gravar as alterações do item 1.');
        } else {
            $fnPrint('Alterações do item 1 gravadas.');
        }
        exit(0);
    } catch (Throwable $e) {
        $fnPrint('ERRO: ' . $e->getMessage());
        exit(1);
    }
}
