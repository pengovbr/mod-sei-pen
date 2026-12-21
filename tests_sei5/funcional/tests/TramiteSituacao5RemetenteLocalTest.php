<?php

use PHPUnit\Framework\Attributes\Depends;

/**
 * Issue #1310 (CT-11 da #1290) - tramite em situacao 5 (recibo enviado pelo destinatario) com remetente local.
 *
 * Contexto: depois que o destinatario recebe o processo e envia o recibo de conclusao, o tramite fica na
 * situacao 5 ate que o remetente processe o recibo localmente (agendamento de recebimento). Nesse intervalo:
 *
 *   (a) o ORG1 (remetente local do tramite) NAO pode ser barrado ao iniciar um novo envio do processo;
 *   (b) o ORG2 (destinatario, cujo remetente e outro orgao) CONTINUA barrado, pois o tramite segue em andamento.
 *
 * Para manter o tramite na situacao 5 de forma deterministica, o recebimento do ORG1 e desativado no
 * agendamento do SEI e o monitoramento de recebimento do ORG1 nao e executado durante os cenarios.
 *
 *   1. ORG1 envia o processo (aberto) para ORG2; ORG2 recebe e envia o recibo; ORG1 nao processa o recibo;
 *   2. ORG2 tenta devolver o processo e deve ser barrado (cenario b);
 *   3. ORG1 envia o processo novamente e nao deve ser barrado (cenario a);
 *   4. ORG1 volta a processar o recibo e o primeiro tramite deve ser concluido.
 *
 * Execution Groups
 * #[Group('execute_alone_group17')]
 */
class TramiteSituacao5RemetenteLocalTest extends FixtureCenarioBaseTestCase
{
    /** Tarefa do SEI: processo em tramitacao externa. */
    const TAREFA_TRAMITE_EXTERNO_EM_ANDAMENTO = 1001;

    /** Tarefa do SEI: tramitacao externa concluida. */
    const TAREFA_TRAMITE_EXTERNO_CONCLUIDO = 1005;

    /** Comando do agendamento que processa o recebimento (e os recibos) no SEI. */
    const COMANDO_AGENDAMENTO_RECEBIMENTO = 'PENAgendamentoRN::processarTarefasRecebimentoPEN';

    /** Passadas extras do monitoramento parcial para o ORG2 despachar o recibo de conclusao. */
    const PASSADAS_PARA_ENVIO_DO_RECIBO = 2;

    public static $remetente;
    public static $destinatario;
    public static $protocolo;

    /** Situacao original (S/N) do agendamento de recebimento do ORG1, para restaurar ao final. */
    public static $situacaoOriginalRecebimento = null;

    /**
     * Configura o mapeamento de envio parcial do orgao informado para a contrapartida.
     *
     * @param array  $arrContrapartida Dados do orgao de destino do mapeamento
     * @param string $strContexto      Contexto do orgao onde o mapeamento e gravado
     * @param bool   $bolAtivar        Define se mantem o processo aberto (multiplos orgaos)
     * @return void
     */
    private function configurarMapeamento(array $arrContrapartida, string $strContexto, bool $bolAtivar): void
    {
        $this->paginaEnvioParcialListar->navegarEnvioParcialListar();
        $this->paginaCadastroMapEnvioCompDigitais->excluirMapeamentosExistentes();

        $this->paginaEnvioParcialListar->navegarEnvioParcialListar();
        $this->paginaCadastroMapEnvioCompDigitais->novo();
        $this->paginaCadastroMapEnvioCompDigitais->setarParametros(
            $arrContrapartida['REP_ESTRUTURAS'],
            $arrContrapartida['NOME_UNIDADE']
        );
        $this->paginaCadastroMapEnvioCompDigitais->salvar();

        $objBanco = new DatabaseUtils($strContexto);

        // Aguarda o mapeamento existir no banco (o salvar pela tela pode retornar antes da gravacao terminar)
        $this->waitUntil(function () use ($objBanco, $arrContrapartida) {
            $arrMapeamento = $objBanco->query(
                'select count(*) as total from md_pen_envio_comp_digitais where id_unidade_pen = ?',
                array($arrContrapartida['ID_ESTRUTURA'])
            );
            return intval($arrMapeamento[0]['TOTAL']) > 0 ? true : null;
        }, PEN_WAIT_TIMEOUT);

        $objBanco->execute(
            'update md_pen_envio_comp_digitais set sin_multiplos_orgaos = ? where id_unidade_pen = ?',
            array($bolAtivar ? 'S' : 'N', $arrContrapartida['ID_ESTRUTURA'])
        );

        // O UPDATE nao reclama quando nao encontra linha: conferir que a flag foi mesmo gravada
        $arrFlag = $objBanco->query(
            'select sin_multiplos_orgaos from md_pen_envio_comp_digitais where id_unidade_pen = ?',
            array($arrContrapartida['ID_ESTRUTURA'])
        );
        $this->assertNotEmpty($arrFlag, 'Pre-condicao: mapeamento para a contrapartida nao gravado em ' . $strContexto);
        $this->assertEquals(
            $bolAtivar ? 'S' : 'N',
            trim((string) $arrFlag[0]['SIN_MULTIPLOS_ORGAOS']),
            'Pre-condicao: flag de multiplos orgaos nao gravada em ' . $strContexto
        );
    }

    /**
     * Encerra as sessoes abertas nos dois orgaos.
     *
     * @return void
     */
    private function encerrarSessoes(): void
    {
        foreach (array(CONTEXTO_ORGAO_A_URL, CONTEXTO_ORGAO_B_URL) as $strUrl) {
            try {
                $this->url($strUrl);
                $this->sairSistema();
            } catch (\Exception $e) {
                // ja estava deslogado neste orgao
            }
        }
    }

    /**
     * Encerra as sessoes e acessa o sistema no orgao informado.
     *
     * @param array $arrOrgao Dados do contexto do orgao
     * @return void
     */
    private function entrarComo(array $arrOrgao): void
    {
        $this->encerrarSessoes();
        $this->acessarSistema($arrOrgao['URL'], $arrOrgao['SIGLA_UNIDADE'], $arrOrgao['LOGIN'], $arrOrgao['SENHA']);
    }

    /**
     * Desativa o agendamento de recebimento do ORG1 (remetente), guardando a situacao original.
     *
     * Sem isso o agendamento do SEI (cron) processaria o recibo sozinho e o tramite sairia da situacao 5.
     *
     * @return void
     */
    private function desativarRecebimentoDoRemetente(): void
    {
        $objBanco = new DatabaseUtils(CONTEXTO_ORGAO_A);
        $arrSituacao = $objBanco->query(
            'select sin_ativo from infra_agendamento_tarefa where comando = ?',
            array(self::COMANDO_AGENDAMENTO_RECEBIMENTO)
        );

        if (self::$situacaoOriginalRecebimento === null && count($arrSituacao) > 0) {
            self::$situacaoOriginalRecebimento = $arrSituacao[0]['SIN_ATIVO'];
        }

        $objBanco->execute(
            'update infra_agendamento_tarefa set sin_ativo = ? where comando = ?',
            array('N', self::COMANDO_AGENDAMENTO_RECEBIMENTO)
        );

        // O UPDATE nao reclama quando nao encontra linha: sem isso o cron concluiria o tramite e o teste ficaria instavel
        $arrConferencia = $objBanco->query(
            'select sin_ativo from infra_agendamento_tarefa where comando = ?',
            array(self::COMANDO_AGENDAMENTO_RECEBIMENTO)
        );
        $this->assertNotEmpty($arrConferencia, 'Pre-condicao: agendamento de recebimento nao encontrado no ORG1.');
        $this->assertEquals(
            'N',
            trim((string) $arrConferencia[0]['SIN_ATIVO']),
            'Pre-condicao: agendamento de recebimento do ORG1 nao foi desativado.'
        );
    }

    /**
     * Restaura o agendamento de recebimento do ORG1 para a situacao original.
     *
     * @return void
     */
    private static function restaurarRecebimentoDoRemetente(): void
    {
        if (self::$situacaoOriginalRecebimento === null) {
            return;
        }

        try {
            $objBanco = new DatabaseUtils(CONTEXTO_ORGAO_A);
            $objBanco->execute(
                'update infra_agendamento_tarefa set sin_ativo = ? where comando = ?',
                array(self::$situacaoOriginalRecebimento, self::COMANDO_AGENDAMENTO_RECEBIMENTO)
            );
        } catch (\Exception $e) {
            // ambiente pode nao estar disponivel no encerramento
        }
    }

    /**
     * Executa um script de monitoramento do modulo dentro do container informado.
     *
     * O helper da classe base e privado e sempre executa o recebimento do ORG1, o que concluiria o tramite.
     *
     * @param string $strContainer Nome do container do orgao
     * @param string $strScript    Nome do script em /opt/sei/scripts/mod-pen
     * @return void
     * @throws \Exception Se o script retornar erro
     */
    private function executarMonitoramentoNoOrgao(string $strContainer, string $strScript): void
    {
        $strComando = sprintf(
            'docker exec -e XDEBUG_MODE=off %s php /opt/sei/scripts/mod-pen/%s 2>&1',
            $strContainer,
            $strScript
        );

        $arrSaida = array();
        $numStatus = 0;
        exec($strComando, $arrSaida, $numStatus);

        if ($numStatus !== 0) {
            throw new \Exception(
                sprintf(
                    'Falha ao processar pendencias em %s (exit=%d). Saida: %s',
                    $strContainer,
                    $numStatus,
                    implode(PHP_EOL, array_slice($arrSaida, -15))
                )
            );
        }
    }

    /**
     * Processa as pendencias do envio do ORG1 e do envio/recebimento do ORG2, sem o recebimento do ORG1.
     *
     * Com isso o ORG2 recebe o processo e envia o recibo, mas o ORG1 nao o processa (situacao 5).
     *
     * @return void
     */
    private function executarPendenciasSemRecebimentoDoRemetente(): void
    {
        $this->executarMonitoramentoNoOrgao('funcional-org1-http-1', 'MonitoramentoEnvioTarefasPEN.php');
        $this->executarMonitoramentoNoOrgao('funcional-org2-http-1', 'MonitoramentoEnvioTarefasPEN.php');
        $this->executarMonitoramentoNoOrgao('funcional-org2-http-1', 'MonitoramentoRecebimentoTarefasPEN.php');
    }

    /**
     * Repete o processamento parcial ate a condicao ser verdadeira ou o limite de ciclos ser atingido.
     *
     * @param callable $fnCondicao   Condicao de parada
     * @param int      $numCiclosMax Numero maximo de ciclos
     * @return bool
     */
    private function processarParcialAte(callable $fnCondicao, int $numCiclosMax = 20): bool
    {
        for ($i = 0; $i < $numCiclosMax; $i++) {
            $this->executarPendenciasSemRecebimentoDoRemetente();
            try {
                if ($fnCondicao()) {
                    return true;
                }
            } catch (\Exception $e) {
                // segue para o proximo ciclo
            }
            sleep(3);
        }
        return false;
    }

    /**
     * Repete o processamento completo (todos os orgaos) ate a condicao ser verdadeira ou o limite ser atingido.
     *
     * @param callable $fnCondicao   Condicao de parada
     * @param int      $numCiclosMax Numero maximo de ciclos
     * @return bool
     */
    private function processarCompletoAte(callable $fnCondicao, int $numCiclosMax = 20): bool
    {
        for ($i = 0; $i < $numCiclosMax; $i++) {
            $this->executarTramitarPendenciasSimples();
            try {
                if ($fnCondicao()) {
                    return true;
                }
            } catch (\Exception $e) {
                // segue para o proximo ciclo
            }
            sleep(3);
        }
        return false;
    }

    /**
     * Conta quantas vezes o processo existe no banco do orgao informado.
     *
     * @param string $strContexto Contexto do orgao
     * @return int
     */
    private function contarProcessoNoOrgao(string $strContexto): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select count(*) as total from protocolo where protocolo_formatado = ?',
            array(self::$protocolo)
        );
        return intval($arrResultado[0]['TOTAL']);
    }

    /**
     * Conta as atividades de uma tarefa do SEI registradas no processo, no orgao informado.
     *
     * @param string $strContexto Contexto do orgao
     * @param int    $numTarefa   Identificador da tarefa do SEI
     * @return int
     */
    private function contarAtividadesDaTarefa(string $strContexto, int $numTarefa): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select count(*) as total
               from atividade a
               join protocolo p on p.id_protocolo = a.id_protocolo
              where p.protocolo_formatado = ?
                and a.id_tarefa = ?',
            array(self::$protocolo, $numTarefa)
        );
        return intval($arrResultado[0]['TOTAL']);
    }

    /**
     * Conta os tramites gravados no orgao remetente (ORG1) para o processo.
     *
     * @return int
     */
    private function contarTramitesDoProcessoNoRemetente(): int
    {
        $objBanco = new DatabaseUtils(CONTEXTO_ORGAO_A);
        $arrResultado = $objBanco->query(
            'select count(*) as total
               from md_pen_tramite t
               join md_pen_processo_eletronico pe on pe.numero_registro = t.numero_registro
              where pe.id_procedimento = (select id_protocolo from protocolo where protocolo_formatado = ?)',
            array(self::$protocolo)
        );
        return intval($arrResultado[0]['TOTAL']);
    }

    /**
     * Envia o processo do ORG1 para o ORG2 sem executar as pendencias (o envio aberto vem do mapeamento).
     *
     * @return void
     */
    private function enviarProcessoDoRemetenteParaDestinatario(): void
    {
        $this->abrirProcesso(self::$protocolo);
        $this->tramitarProcessoExternamente(
            self::$protocolo,
            self::$destinatario['REP_ESTRUTURAS'],
            self::$destinatario['NOME_UNIDADE'],
            self::$destinatario['SIGLA_UNIDADE_HIERARQUIA'],
            false,
            null,
            PEN_WAIT_TIMEOUT,
            false,
            true
        );
    }

    /**
     * Cenario base: ORG1 envia o processo, ORG2 o recebe e envia o recibo, e ORG1 nao processa o recibo.
     *
     * #[Depends('CenarioBaseTestCase::setUpBeforeClass')]
     *
     * @return void
     */
    public function test_enviar_processo_e_manter_tramite_na_situacao_5()
    {
        putenv('DATABASE_HOST=org1-database');
        self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_A);
        self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_B);

        $this->entrarComo(self::$destinatario);
        $this->configurarMapeamento(self::$remetente, CONTEXTO_ORGAO_B, false);

        $this->entrarComo(self::$remetente);
        $this->configurarMapeamento(self::$destinatario, CONTEXTO_ORGAO_A, true);
        $this->desativarRecebimentoDoRemetente();

        $arrProcesso = $this->gerarDadosProcessoTeste(self::$remetente);
        $arrDocumento = $this->gerarDadosDocumentoExternoTeste(self::$remetente);
        $objProtocolo = $this->cadastrarProcessoFixture($arrProcesso);
        $this->cadastrarDocumentoExternoFixture($arrDocumento, $objProtocolo->getDblIdProtocolo());
        self::$protocolo = $objProtocolo->getStrProtocoloFormatado();

        $this->enviarProcessoDoRemetenteParaDestinatario();

        $bolRecebido = $this->processarParcialAte(function () {
            return $this->contarProcessoNoOrgao(CONTEXTO_ORGAO_B) === 1;
        });

        $this->assertTrue($bolRecebido, 'O ORG2 deveria ter recebido o processo.');

        // O recibo de conclusao e enfileirado no recebimento do ORG2 e despachado na passada seguinte do envio
        // do ORG2. Sem estas passadas o tramite ainda nao estaria na situacao 5 (e o novo envio seria barrado).
        for ($numPassada = 0; $numPassada < self::PASSADAS_PARA_ENVIO_DO_RECIBO; $numPassada++) {
            $this->executarPendenciasSemRecebimentoDoRemetente();
            sleep(2);
        }

        $this->assertEquals(
            1,
            $this->contarAtividadesDaTarefa(CONTEXTO_ORGAO_A, self::TAREFA_TRAMITE_EXTERNO_EM_ANDAMENTO),
            'O ORG1 deveria registrar o processo em tramitacao externa.'
        );
        $this->assertEquals(
            0,
            $this->contarAtividadesDaTarefa(CONTEXTO_ORGAO_A, self::TAREFA_TRAMITE_EXTERNO_CONCLUIDO),
            'O ORG1 nao deveria ter concluido o tramite: o recibo ainda nao foi processado (situacao 5).'
        );
        $this->assertEquals(1, $this->contarTramitesDoProcessoNoRemetente(), 'Deveria existir apenas o primeiro tramite no ORG1.');
    }

    /**
     * Cenario (b): o destinatario (remetente do tramite e outro orgao) continua barrado na situacao 5.
     *
     * @return void
     */
    #[Depends('test_enviar_processo_e_manter_tramite_na_situacao_5')]
    public function test_destinatario_continua_barrado_na_situacao_5()
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcesso(self::$protocolo);

        $strMensagem = null;
        try {
            $this->tramitarProcessoExternamenteMultiplosOrgaoDestinatario(false);
        } catch (\Exception $e) {
            $strMensagem = $e->getMessage();
        }

        $this->assertNotNull(
            $strMensagem,
            'O ORG2 nao deveria conseguir devolver o processo enquanto o tramite esta em andamento (situacao 5).'
        );
        $this->assertStringContainsString('possui uma tram', $strMensagem);
        $this->assertStringContainsString('em andamento', $strMensagem);
    }

    /**
     * Cenario (a): o remetente local nao e barrado ao enviar novamente na situacao 5 (#1290).
     *
     * O helper de envio lanca excecao se a tela exibir o alerta de bloqueio; alem disso e validado que um
     * novo tramite foi gerado no ORG1.
     *
     * @return void
     */
    #[Depends('test_destinatario_continua_barrado_na_situacao_5')]
    public function test_remetente_local_nao_e_barrado_na_situacao_5()
    {
        $this->entrarComo(self::$remetente);
        $this->enviarProcessoDoRemetenteParaDestinatario();

        $this->assertEquals(
            2,
            $this->contarTramitesDoProcessoNoRemetente(),
            'ISSUE #1310: o novo envio do remetente local na situacao 5 deveria gerar um novo tramite.'
        );
    }

    /**
     * Ao voltar a processar o recebimento do ORG1, o primeiro tramite deve ser concluido.
     *
     * @return void
     */
    #[Depends('test_remetente_local_nao_e_barrado_na_situacao_5')]
    public function test_tramite_e_concluido_ao_processar_recibo_no_remetente()
    {
        self::restaurarRecebimentoDoRemetente();

        $bolConcluido = $this->processarCompletoAte(function () {
            return $this->contarAtividadesDaTarefa(CONTEXTO_ORGAO_A, self::TAREFA_TRAMITE_EXTERNO_CONCLUIDO) >= 1;
        });

        $this->assertTrue(
            $bolConcluido,
            'O ORG1 deveria concluir o tramite apos processar o recibo enviado pelo ORG2.'
        );
    }

    /**
     * Restaura o agendamento do ORG1 e remove os mapeamentos de envio parcial criados pelo teste.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        self::restaurarRecebimentoDoRemetente();

        foreach (array(CONTEXTO_ORGAO_A, CONTEXTO_ORGAO_B) as $strContexto) {
            try {
                $objBanco = new DatabaseUtils($strContexto);
                $objBanco->execute('delete from md_pen_envio_comp_digitais', array());
            } catch (\Exception $e) {
                // ambiente pode nao estar disponivel no encerramento
            }
        }

        parent::tearDownAfterClass();
    }
}
