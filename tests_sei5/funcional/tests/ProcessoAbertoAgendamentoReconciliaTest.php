<?php

use PHPUnit\Framework\Attributes\Depends;

/**
 * CT-13 (issue #1123): o agendamento do modulo destrava o processo no orgao que pediu a
 * sincronizacao quando o tramite e cancelado do lado da ORIGEM.
 *
 * O pedido de sincronizacao BLOQUEIA o processo no orgao que o solicitou
 * (pen_procedimento_sincronizar.php chama bloquearProcesso antes de falar com o barramento) e
 * deixa aberta a atividade PEN_PEDIDO_SINC_MANUAL_MULTIPLOS_ORGAOS. Se o tramite morre do outro
 * lado -- cancelado no portal do Tramita GOV.BR, situacao 0 -> 7 --, nenhuma mensagem chega ao
 * solicitante: antes da #1123 o processo ficava bloqueado para sempre, sem andamento que
 * explicasse o motivo.
 *
 * A reconciliacao vive em PendenciasTramiteRN::processarSolicitacoesSincronizacaoPendentes(),
 * executada ao fim de cada ciclo de receberPendencias(). Dai o caso de teste ser disparado pela
 * tela de Agendamentos (PENAgendamentoRN::processarTarefasRecebimentoPEN), e nao pelos scripts
 * de monitoramento: e o caminho que o usuario tem em maos quando o processo trava.
 *
 * Esperado (CT-13): processo desbloqueado no orgao B e andamento de cancelamento registrado.
 *
 * ARMADILHA: entre o pedido de sincronizacao e o cancelamento este teste NAO pode processar
 * pendencias (executarTramitarPendenciasSimples). Uma unica rodada faz a origem atender o pedido
 * -- PendenciasTramiteRN encaminha a situacao 0 para SincronizacaoExpedirProcedimentoRN -- e o
 * tramite sai da situacao 0, que e justamente a pre-condicao descrita no caso de teste.
 *
 * Configuracao do mapeamento igual a de ProcessoAbertoSincronizacaoFluxoTest: a flag
 * sin_multiplos_orgaos fica 'S' so na ORIGEM, que e o estado real de campo.
 *
 * Execution Groups
 * #[Group('execute_alone_group15')]
 */
class ProcessoAbertoAgendamentoReconciliaTest extends FixtureCenarioBaseTestCase
{
    /** Rotulo do agendamento do modulo, como a tela de Agendamentos o exibe. */
    const AGENDAMENTO_RECEBIMENTO = 'PENAgendamentoRN :: processarTarefasRecebimentoPEN';

    /** Conteiner do orgao de ORIGEM, de onde parte o cancelamento do tramite. */
    const CONTAINER_ORIGEM = 'funcional-org1-http-1';

    /** Apoio montado em assets/config; ver o cabecalho do proprio arquivo. */
    const SCRIPT_CANCELAMENTO = '/opt/sei/config/mod-pen/pen_cancelar_tramite_barramento.php';

    /** Situacoes do Tramita GOV.BR usadas aqui (ProcessoEletronicoRN). */
    const SITUACAO_SOLICITACAO_PENDENTE = 0;
    const SITUACAO_CANCELADO = 7;

    /** protocolo.sta_estado de processo bloqueado (ProtocoloRN::$TE_PROCEDIMENTO_BLOQUEADO). */
    const ESTADO_BLOQUEADO = '4';

    /** Tarefas do modulo conferidas no banco. */
    const TAREFA_PEDIDO_SINCRONIZACAO = 'PEN_PEDIDO_SINC_MANUAL_MULTIPLOS_ORGAOS';
    const TAREFA_SINCRONIZACAO_CANCELADA = 'PEN_SINC_MULTIPLOS_ORGAOS_CANCELADO';

    public static $remetente;
    public static $destinatario;
    public static $processoTeste;
    public static $numeroRegistro;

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

    private function entrarComo(array $arrOrgao): void
    {
        $this->encerrarSessoes();
        $this->acessarSistema(
            $arrOrgao['URL'],
            $arrOrgao['SIGLA_UNIDADE'],
            $arrOrgao['LOGIN'],
            $arrOrgao['SENHA']
        );
    }

    /**
     * Cria o Mapeamento de Envio Parcial para a contraparte.
     * $bolAtivar so vale para quem ORIGINA o envio com processo aberto.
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
        sleep(1);

        $objBanco = new DatabaseUtils($strContexto);
        $objBanco->execute(
            'update md_pen_envio_comp_digitais set sin_multiplos_orgaos = ? where id_unidade_pen = ?',
            array($bolAtivar ? 'S' : 'N', $arrContrapartida['ID_ESTRUTURA'])
        );

        $arrFlag = $objBanco->query(
            'select sin_multiplos_orgaos from md_pen_envio_comp_digitais where id_unidade_pen = ?',
            array($arrContrapartida['ID_ESTRUTURA'])
        );
        $this->assertNotEmpty(
            $arrFlag,
            'Pre-condicao: Mapeamento de Envio Parcial nao gravado para a estrutura '
                . $arrContrapartida['ID_ESTRUTURA'] . ' no contexto ' . $strContexto . '.'
        );
        $this->assertEquals(
            $bolAtivar ? 'S' : 'N',
            trim((string) $arrFlag[0]['SIN_MULTIPLOS_ORGAOS']),
            'Pre-condicao: a flag de multiplos orgaos nao ficou no estado esperado.'
        );
    }

    /**
     * Abre o processo e so devolve quando a arvore terminou de montar.
     *
     * abrirProcesso() da classe base retorna sem garantir que a tela carregou: se nao achar o
     * processo no Controle de Processos ela cai numa busca alternativa e nao confere o resultado.
     * Sob carga de suite o comando seguinte procura o iframe da arvore antes de ele existir e o
     * teste morre com "Unable to locate element: //iframe[@id='ifrArvore']".
     */
    private function abrirProcessoEAguardarArvore(string $strProtocolo): void
    {
        $this->abrirProcesso($strProtocolo);

        try {
            $this->waitUntil(function () {
                try {
                    $this->paginaBase->frame(null);
                    $this->paginaBase->elByXPath("//iframe[@id='ifrArvore' or @name='ifrArvore']");
                    return true;
                } catch (\Exception $e) {
                    return null;
                }
            }, PEN_WAIT_TIMEOUT);
        } catch (\Exception $e) {
            throw new \Exception(
                'ARVORE NAO MONTOU apos abrir ' . $strProtocolo . '. ' . $this->diagnosticarTela(),
                0,
                $e
            );
        }

        $this->paginaBase->frame(null);
    }

    /**
     * Coleta o estado da tela para diagnostico quando uma espera esgota.
     * Cada leitura vai em try/catch proprio: se o navegador estiver num estado ruim, uma falha
     * aqui nao pode mascarar o erro original.
     */
    private function diagnosticarTela(): string
    {
        $arrInfo = array();

        try { $arrInfo[] = 'url=' . self::$driver->getCurrentURL(); }
        catch (\Exception $e) { $arrInfo[] = 'url=<indisponivel>'; }

        try { $arrInfo[] = 'titulo=' . $this->paginaBase->titulo(); }
        catch (\Exception $e) { $arrInfo[] = 'titulo=<indisponivel>'; }

        try {
            $strTexto = preg_replace('/\s+/', ' ', $this->paginaBase->getConteudoBody());
            $arrInfo[] = 'corpo="' . substr($strTexto, 0, 300) . '"';
        } catch (\Exception $e) {
            $arrInfo[] = 'corpo=<indisponivel>';
        }

        return implode(' | ', $arrInfo);
    }

    private function processarPendenciasAte(callable $fnCondicao, int $numCiclosMax = 45): void
    {
        for ($i = 0; $i < $numCiclosMax; $i++) {
            $this->executarTramitarPendenciasSimples();

            // Espera pelo EFEITO, nao pelo relogio: o monitoramento processa um lote limitado por
            // execucao e, dentro da suite, a fila deste tramite entra atras das pendencias
            // deixadas pelas classes anteriores.
            try {
                if ($fnCondicao()) {
                    return;
                }
            } catch (\Exception $e) {
                // segue para o proximo ciclo
            }

            sleep(3);
        }
    }

    /**
     * Conta os documentos do processo direto no banco do orgao informado.
     *
     * Serve como CONDICAO de espera, onde a leitura pela arvore nao pode ser usada: aquela dirige
     * o navegador e, com o processo ainda ausente, gasta o PEN_WAIT_TIMEOUT inteiro por ciclo.
     */
    private function contarDocumentosNoBanco(string $strContexto): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select count(*) as total from documento
              where id_procedimento = (select id_protocolo from protocolo
                                        where protocolo_formatado = ?)',
            array(self::$processoTeste['PROTOCOLO'])
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    private function incluirDocumentoExterno(array $arrOrgao, string $strContextoBanco, string $strArquivo): void
    {
        putenv('DATABASE_HOST=' . $strContextoBanco);
        $arrDados = $this->gerarDadosDocumentoExternoTeste($arrOrgao, $strArquivo);
        $objProtocoloDTO = $this->consultarProcessoFixture(
            self::$processoTeste['PROTOCOLO'],
            ProtocoloRN::$TP_PROCEDIMENTO
        );
        $this->cadastrarDocumentoExternoFixture($arrDados, $objProtocoloDTO->getDblIdProtocolo());
    }

    /**
     * Aciona o botao de sincronizar e fecha o alerta de confirmacao.
     * Sem fechar, o proximo comando do Selenium falha com "unexpected alert open".
     */
    private function solicitarSincronizacaoEConfirmar(): void
    {
        $this->paginaProcesso->solicitarSincronizacao('Sincronizar Processo');

        $strAlerta = $this->paginaBase->alertTextAndClose(true);

        $this->assertStringContainsString(
            'de sincroniza',
            $strAlerta,
            'A solicitacao de sincronizacao nao foi confirmada.'
        );
    }

    /**
     * Espera uma condicao de banco pelo EFEITO, e nao por tempo fixo.
     *
     * O bloqueio e o desbloqueio do processo sao gravados no fim das rotinas que os provocam,
     * depois de documentos e andamentos. Conferir logo apos a acao da tela daria corrida: o teste
     * leria o estado anterior e falharia sem defeito algum na aplicacao.
     */
    private function aguardarCondicao(callable $fnCondicao, int $numSegundos = 60): bool
    {
        $numLimite = time() + $numSegundos;

        do {
            try {
                if ($fnCondicao()) {
                    return true;
                }
            } catch (\Exception $e) {
                // consulta falhou neste ciclo; tenta de novo enquanto houver tempo
            }

            sleep(2);
        } while (time() < $numLimite);

        return false;
    }

    /** protocolo.sta_estado do processo no orgao informado. */
    private function consultarEstadoProtocolo(string $strContexto): string
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select sta_estado from protocolo where protocolo_formatado = ?',
            array(self::$processoTeste['PROTOCOLO'])
        );

        return empty($arrResultado) ? '' : trim((string) $arrResultado[0]['STA_ESTADO']);
    }

    private function processoBloqueado(string $strContexto): bool
    {
        return $this->consultarEstadoProtocolo($strContexto) === self::ESTADO_BLOQUEADO;
    }

    /** Andamentos do processo lancados por uma tarefa do modulo, pelo id_tarefa_modulo. */
    private function contarAndamentos(string $strContexto, string $strIdTarefaModulo): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select count(*) as total
               from atividade a
              inner join tarefa t on t.id_tarefa = a.id_tarefa
              where a.id_protocolo = (select id_protocolo from protocolo where protocolo_formatado = ?)
                and t.id_tarefa_modulo = ?',
            array(self::$processoTeste['PROTOCOLO'], $strIdTarefaModulo)
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    /** Andamentos ainda abertos (dth_conclusao nula) de uma tarefa do modulo. */
    private function contarAndamentosAbertos(string $strContexto, string $strIdTarefaModulo): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select count(*) as total
               from atividade a
              inner join tarefa t on t.id_tarefa = a.id_tarefa
              where a.id_protocolo = (select id_protocolo from protocolo where protocolo_formatado = ?)
                and t.id_tarefa_modulo = ?
                and a.dth_conclusao is null',
            array(self::$processoTeste['PROTOCOLO'], $strIdTarefaModulo)
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    /**
     * NRE do processo, usado para localizar o tramite no Tramita GOV.BR.
     */
    private function consultarNumeroRegistro(string $strContexto): string
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select distinct pe.numero_registro
               from md_pen_processo_eletronico pe
              where pe.id_procedimento = (select id_protocolo from protocolo
                                           where protocolo_formatado = ?)',
            array(self::$processoTeste['PROTOCOLO'])
        );

        $this->assertCount(
            1,
            $arrResultado,
            'Esperado exatamente um NRE para o processo ' . self::$processoTeste['PROTOCOLO']
                . ' no contexto ' . $strContexto . '.'
        );

        return trim((string) $arrResultado[0]['NUMERO_REGISTRO']);
    }

    /**
     * Cancela o tramite no barramento a partir do conteiner da ORIGEM, como faria o portal do
     * Tramita GOV.BR. Devolve as chaves impressas pelo script de apoio.
     */
    private function cancelarTramiteNaOrigem(string $strNumeroRegistro, int $numSituacaoEsperada): array
    {
        $strComando = sprintf(
            'docker exec -e XDEBUG_MODE=off %s php %s %s %d 2>&1',
            self::CONTAINER_ORIGEM,
            self::SCRIPT_CANCELAMENTO,
            escapeshellarg($strNumeroRegistro),
            $numSituacaoEsperada
        );

        $arrSaida = array();
        $numStatus = 0;
        exec($strComando, $arrSaida, $numStatus);

        $strSaida = implode(PHP_EOL, $arrSaida);

        $this->assertSame(
            0,
            $numStatus,
            sprintf(
                "Falha ao cancelar o tramite do NRE %s pelo orgao de origem (exit=%d)." . PHP_EOL
                . "Comando: %s" . PHP_EOL . "Saida:" . PHP_EOL . "%s",
                $strNumeroRegistro,
                $numStatus,
                $strComando,
                $strSaida
            )
        );

        $arrResultado = array();
        foreach ($arrSaida as $strLinha) {
            if (preg_match('/^([A-Z_]+)=(.*)$/', trim($strLinha), $arrCampos)) {
                $arrResultado[$arrCampos[1]] = trim($arrCampos[2]);
            }
        }

        return $arrResultado;
    }

    /**
     * Executa o agendamento do modulo pela tela de Agendamentos do orgao de destino.
     */
    private function executarAgendamentoRecebimento(): void
    {
        $this->entrarComo(self::$destinatario);
        $this->paginaAgendamentos->navegarAgendamento();
        $this->paginaAgendamentos->executarAgendamento(self::AGENDAMENTO_RECEBIMENTO);
    }

    /**
     * Dispara o agendamento e espera o desbloqueio do processo no orgao de destino.
     *
     * O agendamento nao processa nada na propria requisicao: ele apenas sobe o worker de
     * monitoramento em segundo plano (PendenciasTramiteRN::inicializarMonitoramentoRecebimentoPendencias),
     * e a reconciliacao so acontece ao fim do ciclo, depois das pendencias de recebimento. Por
     * isso a espera e pelo EFEITO no banco, e nao por um tempo fixo.
     *
     * Em producao o agendamento do SEI repete sozinho; aqui ele e disparado a mao, entao o laco
     * tenta algumas vezes: com a fila carregada pelas classes anteriores, um ciclo pode terminar
     * antes de chegar a este processo.
     */
    private function aguardarDesbloqueio(int $numTentativas = 3, int $numSegundosPorTentativa = 120): bool
    {
        for ($numTentativa = 0; $numTentativa < $numTentativas; $numTentativa++) {
            $this->executarAgendamentoRecebimento();

            $bolDesbloqueado = $this->aguardarCondicao(function () {
                return !$this->processoBloqueado(CONTEXTO_ORGAO_B);
            }, $numSegundosPorTentativa);

            if ($bolDesbloqueado) {
                return true;
            }
        }

        return false;
    }

    /**
     * Pre-condicao do CT-13: processo aberto enviado da origem para o destino.
     *
     * #[Depends('CenarioBaseTestCase::setUpBeforeClass')]
     */
    public function test_enviar_processo_aberto_para_o_destino()
    {
        putenv('DATABASE_HOST=org1-database');

        self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_A);
        self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_B);

        // Destino: mapeamento SEM a flag - estado real de campo.
        $this->entrarComo(self::$destinatario);
        $this->configurarMapeamento(self::$remetente, CONTEXTO_ORGAO_B, false);

        // Origem: mapeamento COM a flag - so ela origina.
        $this->entrarComo(self::$remetente);
        $this->configurarMapeamento(self::$destinatario, CONTEXTO_ORGAO_A, true);

        self::$processoTeste = $this->gerarDadosProcessoTeste(self::$remetente);
        $objProtocoloDTO = $this->cadastrarProcessoFixture(self::$processoTeste);

        $arrDocumento = $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_pequeno_A.pdf');
        $this->cadastrarDocumentoExternoFixture($arrDocumento, $objProtocoloDTO->getDblIdProtocolo());

        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->tramitarProcessoExternamente(
            self::$processoTeste['PROTOCOLO'],
            self::$destinatario['REP_ESTRUTURAS'],
            self::$destinatario['NOME_UNIDADE'],
            self::$destinatario['SIGLA_UNIDADE_HIERARQUIA'],
            false,
            null,
            PEN_WAIT_TIMEOUT,
            true,
            true
        );

        $this->processarPendenciasAte(function () {
            return $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B) === 1;
        });

        $this->assertEquals(
            1,
            $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B),
            'Pre-condicao: o destino deveria ter recebido o documento da origem.'
        );

        // O recebimento bloqueia e desbloqueia o processo; sem esta conferencia, um processo que
        // chegasse bloqueado faria o CT-13 passar pelo motivo errado.
        $this->assertTrue(
            $this->aguardarCondicao(function () {
                return !$this->processoBloqueado(CONTEXTO_ORGAO_B);
            }),
            'Pre-condicao: o processo recebido deveria estar desbloqueado no destino, e esta com '
                . 'protocolo.sta_estado = ' . $this->consultarEstadoProtocolo(CONTEXTO_ORGAO_B) . '.'
        );
    }

    /**
     * Pre-condicao do CT-13: o pedido de sincronizacao bloqueia o processo no orgao B e o
     * tramite fica parado na situacao 0, aguardando a origem.
     *
     * Nenhuma pendencia e processada aqui, de proposito (ver ARMADILHA no cabecalho da classe).
     */
    #[Depends('test_enviar_processo_aberto_para_o_destino')]
    public function test_pedido_de_sincronizacao_bloqueia_processo_no_destino()
    {
        // Documento novo na origem: da ao pedido de sincronizacao algo a trazer, como no uso real.
        $this->incluirDocumentoExterno(self::$remetente, 'org1-database', 'arquivo_pequeno_B.pdf');

        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);

        $this->assertTrue(
            $this->paginaProcesso->validarBotaoExiste('Sincronizar Processo'),
            'Pre-condicao: o botao Sincronizar Processo deveria estar disponivel no destino.'
        );

        $this->solicitarSincronizacaoEConfirmar();

        // O bloqueio acontece na mesma requisicao do pedido, mas a tela so volta depois do
        // redirecionamento; a espera evita corrida com o fim do carregamento.
        $this->assertTrue(
            $this->aguardarCondicao(function () {
                return $this->processoBloqueado(CONTEXTO_ORGAO_B);
            }),
            'Pre-condicao: o pedido de sincronizacao deveria bloquear o processo no orgao B '
                . '(protocolo.sta_estado = ' . self::ESTADO_BLOQUEADO . ').'
        );

        $this->assertSame(
            1,
            $this->contarAndamentosAbertos(CONTEXTO_ORGAO_B, self::TAREFA_PEDIDO_SINCRONIZACAO),
            'Pre-condicao: o orgao B deveria ter uma atividade de pedido de sincronizacao aberta. '
                . 'Sem ela a reconciliacao do agendamento nem olha para este processo.'
        );

        self::$numeroRegistro = $this->consultarNumeroRegistro(CONTEXTO_ORGAO_B);

        $this->assertNotEmpty(
            self::$numeroRegistro,
            'Pre-condicao: NRE do processo nao localizado no orgao B.'
        );
    }

    /**
     * CT-13: com o tramite cancelado na origem, o agendamento do modulo desbloqueia o processo
     * no orgao B e registra o andamento de cancelamento.
     */
    #[Depends('test_pedido_de_sincronizacao_bloqueia_processo_no_destino')]
    public function test_ct13_agendamento_destrava_sincronizacao_cancelada_na_origem()
    {
        // Cancelamento do lado da ORIGEM, equivalente ao feito pelo portal: situacao 0 -> 7.
        $arrResultado = $this->cancelarTramiteNaOrigem(
            self::$numeroRegistro,
            self::SITUACAO_SOLICITACAO_PENDENTE
        );

        $this->assertSame(
            self::SITUACAO_CANCELADO,
            isset($arrResultado['SITUACAO_ATUAL']) ? (int) $arrResultado['SITUACAO_ATUAL'] : -1,
            'Pre-condicao: o tramite do NRE ' . self::$numeroRegistro . ' deveria ficar na situacao '
                . self::SITUACAO_CANCELADO . ' (cancelado) no Tramita GOV.BR.'
        );

        // O cancelamento na origem nao fala com o orgao B: ele continua bloqueado, e e esse
        // estado que o agendamento precisa resolver.
        $this->assertTrue(
            $this->processoBloqueado(CONTEXTO_ORGAO_B),
            'Pre-condicao: o processo deveria continuar bloqueado no orgao B logo apos o '
                . 'cancelamento na origem.'
        );

        $this->assertSame(
            0,
            $this->contarAndamentos(CONTEXTO_ORGAO_B, self::TAREFA_SINCRONIZACAO_CANCELADA),
            'Pre-condicao: o orgao B nao deveria ter andamento de cancelamento antes do agendamento.'
        );

        $this->assertTrue(
            $this->aguardarDesbloqueio(),
            'CT-13: o agendamento do modulo nao desbloqueou o processo no orgao B. '
                . 'protocolo.sta_estado continua ' . $this->consultarEstadoProtocolo(CONTEXTO_ORGAO_B) . '. '
                . 'Ver PendenciasTramiteRN::processarSolicitacoesSincronizacaoPendentes().'
        );

        $this->assertGreaterThanOrEqual(
            1,
            $this->contarAndamentos(CONTEXTO_ORGAO_B, self::TAREFA_SINCRONIZACAO_CANCELADA),
            'CT-13: o desbloqueio veio sem o andamento de cancelamento ('
                . self::TAREFA_SINCRONIZACAO_CANCELADA . '). Sem ele o usuario nao tem como saber '
                . 'por que a sincronizacao terminou.'
        );

        // E o andamento precisa chegar a tela, nao so ao banco.
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->paginaProcesso->navegarParaConsultarAndamentos();

        $this->assertTrue(
            $this->paginaConsultarAndamentos->contemTramite('foi cancelada pelo sistema de origem'),
            'CT-13: o andamento de cancelamento da sincronizacao nao aparece em Consultar Andamento '
                . 'no orgao B.'
        );
    }

    /**
     * Deixa o ambiente neutro. Duas limpezas:
     *
     * - os mapeamentos, porque a flag sobrevive a classe e faria os testes seguintes tramitarem
     *   em modo multiplos orgaos sem pedir;
     * - a atividade de pedido de sincronizacao, que este teste abandona de proposito. Enquanto ela
     *   ficar aberta, TODO ciclo de monitoramento do orgao B reentra na reconciliacao deste
     *   processo e lanca mais um andamento de cancelamento, poluindo o historico e gastando uma
     *   consulta ao barramento por ciclo no resto da suite. O proprio modulo conclui essa
     *   atividade a cada novo pedido (pen_procedimento_sincronizar.php).
     */
    public static function tearDownAfterClass(): void
    {
        // is_array: quando o primeiro teste falha antes de criar o processo, $processoTeste segue
        // nulo e o acesso ao indice emitiria warning no encerramento da classe.
        if (is_array(self::$processoTeste) && !empty(self::$processoTeste['PROTOCOLO'])) {
            try {
                $objBanco = new DatabaseUtils(CONTEXTO_ORGAO_B);
                $objBanco->execute(
                    'update atividade
                        set dth_conclusao = CURRENT_TIMESTAMP, id_usuario_conclusao = id_usuario
                      where id_protocolo = (select id_protocolo from protocolo
                                             where protocolo_formatado = ?)
                        and id_tarefa = (select id_tarefa from tarefa where id_tarefa_modulo = ?)
                        and dth_conclusao is null',
                    array(self::$processoTeste['PROTOCOLO'], self::TAREFA_PEDIDO_SINCRONIZACAO)
                );
            } catch (\Exception $e) {
                // ambiente pode nao estar disponivel no encerramento
            }
        }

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
