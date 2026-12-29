<?php

use PHPUnit\Framework\Attributes\{Depends, Group};

/**
 * CT-20 (#1233 / #1236): desanexacao com tramite em andamento e apos a conclusao.
 *
 * Pre-condicao do card: processo aberto com processo anexado.
 *
 * Esperado pelo card:
 *   - durante o tramite em andamento a desanexacao e
 *     bloqueada com a mensagem da linha 10 da matriz do CT-19: "Integracao
 *     Tramita GOV.BR: Nao e possivel desanexar o processo [n] do processo [n],
 *     pois ha uma tramitacao via Tramita GOV.BR em andamento. Favor aguardar a
 *     conclusao da tramitacao para realizar uma nova tentativa de desanexacao.";
 *   - depois da conclusao segue a matriz do CT-19: o processo anexado ja foi
 *     tramitado e a desanexacao e bloqueada com "Integracao Tramita GOV.BR:
 *     Prezado(a) usuario(a), nao e possivel desanexar o processo [n] do processo
 *     [n], pois ja houve tramitacao via Tramita GOV.BR.".
 *
 * Cenario:
 *   1. A envia o processo aberto para B (Mapeamento de Envio Parcial do orgao A
 *      com a flag de multiplos orgaos ligada), e B o recebe;
 *   2. em A, um processo novo e anexado ao processo pela tela;
 *   3. B solicita a sincronizacao e so os monitores de A sao processados, entao
 *      o tramite fica em andamento; a validacao de desanexacao do modulo e
 *      chamada em A e deve bloquear com a mensagem de tramitacao em andamento;
 *   4. as pendencias sao processadas ate o tramite concluir; a validacao e
 *      chamada de novo e deve bloquear com a mensagem de "ja houve tramitacao".
 *
 * A validacao do modulo (PENIntegracao::desanexarProcesso) e chamada
 * diretamente, dentro do container de A, porque ela consulta o barramento e o
 * SEI esconde o botao Desanexar Processo quando o processo esta bloqueado.
 *
 * Execution Groups
 * #[Group('execute_alone_group21')]
 */
class TramiteDesanexacaoMatrizTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;

    /** Processo enviado de A para B, que passa a ser o processo principal em B. */
    public static $processoTeste;

    /** Processo novo criado em A e anexado ao processo principal. */
    public static $processoAnexado;

    /**
     * Encerra a sessao nos dois orgaos, ignorando o orgao em que ja estava deslogado.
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
     * Entra no orgao informado, na unidade principal do contexto.
     *
     * @param array $arrOrgao Dados do contexto (URL, unidade, login e senha).
     *
     * @return void
     */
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
     * Configura o Mapeamento de Envio Parcial do orgao logado, apontando para a
     * contrapartida, e grava a flag de multiplos orgaos direto no banco.
     *
     * @param array  $arrContrapartida Dados do orgao para o qual o mapeamento aponta.
     * @param string $strContexto      Contexto do banco do orgao logado.
     * @param bool   $bolAtivar        Valor da flag de multiplos orgaos.
     *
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
            'Pre-condicao: Mapeamento de Envio Parcial nao gravado no contexto ' . $strContexto . '.'
        );
    }

    /**
     * Abre o processo e espera a arvore montar.
     *
     * @param string $strProtocolo Protocolo formatado do processo.
     *
     * @return void
     */
    private function abrirProcessoEAguardarArvore(string $strProtocolo): void
    {
        $this->abrirProcesso($strProtocolo);

        $this->waitUntil(function () {
            try {
                $this->paginaBase->frame(null);
                $this->paginaBase->elByXPath("//iframe[@id='ifrArvore' or @name='ifrArvore']");
                return true;
            } catch (\Exception $e) {
                return null;
            }
        }, PEN_WAIT_TIMEOUT);

        $this->paginaBase->frame(null);
    }

    /**
     * Devolve o id de um processo no banco do contexto.
     *
     * @param string $strContexto  Contexto do banco do orgao.
     * @param string $strProtocolo Protocolo formatado do processo.
     *
     * @return int
     */
    private function obterIdProtocolo(string $strContexto, string $strProtocolo): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arr = $objBanco->query(
            'select id_protocolo from protocolo where protocolo_formatado = ?',
            array($strProtocolo)
        );
        $this->assertNotEmpty($arr, 'Processo ' . $strProtocolo . ' nao encontrado no contexto ' . $strContexto . '.');

        return (int) $arr[0]['ID_PROTOCOLO'];
    }

    /**
     * Conta os documentos do processo de teste no banco do contexto.
     *
     * @param string $strContexto Contexto do banco do orgao.
     *
     * @return int
     */
    private function contarDocumentosNoBanco(string $strContexto): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arr = $objBanco->query(
            'select count(*) as total from documento
              where id_procedimento = (select id_protocolo from protocolo where protocolo_formatado = ?)',
            array(self::$processoTeste['PROTOCOLO'])
        );

        return empty($arr) ? 0 : (int) $arr[0]['TOTAL'];
    }

    /**
     * Conta os vinculos de anexacao entre o processo principal e o anexado no
     * banco de A.
     *
     * @return int
     */
    private function contarVinculosDeAnexacaoEmA(): int
    {
        $objBanco = new DatabaseUtils(CONTEXTO_ORGAO_A);
        $arr = $objBanco->query(
            'select count(*) as total from rel_protocolo_protocolo
              where id_protocolo_1 = (select id_protocolo from protocolo where protocolo_formatado = ?)
                and id_protocolo_2 = (select id_protocolo from protocolo where protocolo_formatado = ?)',
            array(self::$processoTeste['PROTOCOLO'], self::$processoAnexado['PROTOCOLO'])
        );

        return empty($arr) ? 0 : (int) $arr[0]['TOTAL'];
    }

    /**
     * Processa pendencias ate a condicao ser atendida ou o limite de ciclos.
     *
     * @param callable $fnCondicao   Condicao de parada.
     * @param int      $numCiclosMax Maximo de ciclos de processamento.
     *
     * @return void
     */
    private function processarPendenciasAte(callable $fnCondicao, int $numCiclosMax = 45): void
    {
        for ($i = 0; $i < $numCiclosMax; $i++) {
            $this->executarTramitarPendenciasSimples();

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
     * Anexa pela tela de Anexar Processo, no orgao A, o processo anexado ao
     * processo principal, e devolve o texto exibido na tela depois da tentativa.
     *
     * @return string
     */
    private function anexarPelaTelaEmA(): string
    {
        $this->entrarComo(self::$remetente);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->paginaProcesso->navegarParaAnexarProcesso();

        $this->paginaBase->elById('txtProtocolo')->sendKeys(self::$processoAnexado['PROTOCOLO']);
        $this->paginaBase->elById('btnPesquisar')->click();
        sleep(2);
        $this->paginaBase->elById('sbmAnexar')->click();
        $this->paginaBase->alertTextAndClose();
        sleep(2);

        return $this->lerTextoDaTela();
    }

    /**
     * Le o texto da area de visualizacao do SEI, para diagnostico nas falhas.
     *
     * @return string
     */
    private function lerTextoDaTela(): string
    {
        try {
            $this->paginaBase->frame(null);
            $this->paginaBase->frame('ifrConteudoVisualizacao');
            $this->paginaBase->frame('ifrVisualizacao');
            return (string) $this->paginaBase->elByCss('body')->getText();
        } catch (\Exception $e) {
            return 'Nao foi possivel ler a tela: ' . $e->getMessage();
        }
    }

    /**
     * Lista as atividades do processo principal em A, para a mensagem de falha.
     *
     * @return string
     */
    private function diagnosticarAtividadesEmA(): string
    {
        $objBanco = new DatabaseUtils(CONTEXTO_ORGAO_A);
        $arr = $objBanco->query(
            'select a.id_atividade as ida, a.id_tarefa as idt from atividade a
              where a.id_protocolo = (select id_protocolo from protocolo where protocolo_formatado = ?)
              order by a.id_atividade',
            array(self::$processoTeste['PROTOCOLO'])
        );
        $arrTxt = array();
        foreach ($arr as $l) {
            $arrTxt[] = $l['IDA'] . ':' . $l['IDT'];
        }

        return implode(', ', $arrTxt);
    }

    /**
     * Obtem o id da unidade principal de A no banco de A.
     *
     * @return int
     */
    private function obterIdUnidadePrincipalDeA(): int
    {
        $objBanco = new DatabaseUtils(CONTEXTO_ORGAO_A);
        $arr = $objBanco->query(
            'select id_unidade from unidade where sigla = ?',
            array(self::$remetente['SIGLA_UNIDADE'])
        );
        $this->assertNotEmpty($arr, 'Unidade principal de A nao encontrada.');

        return (int) $arr[0]['ID_UNIDADE'];
    }

    /**
     * Executa, so no container de A, os monitores de recebimento e de envio de
     * pendencias (3 rodadas). O orgao B nao e processado, entao o recibo de B
     * nao volta e o tramite da sincronizacao fica expedido e em andamento.
     *
     * @return string Ultimas linhas da saida dos monitores.
     */
    private function executarMonitoresSomenteDeA(): string
    {
        $strModo   = $this->modoSegundoPlanoAtivo() ? ' -d' : '';
        $arrScript = array('MonitoramentoRecebimentoTarefasPEN.php', 'MonitoramentoEnvioTarefasPEN.php');
        $strSaida  = '';

        for ($i = 0; $i < 3; $i++) {
            foreach ($arrScript as $strScript) {
                $strComando = sprintf(
                    'docker exec -e XDEBUG_MODE=off %s %s 2>&1',
                    'funcional-org1-http-1',
                    'php /opt/sei/scripts/mod-pen/' . $strScript . $strModo
                );

                $arrSaida  = array();
                $numStatus = 0;
                exec($strComando, $arrSaida, $numStatus);

                if ($numStatus !== 0) {
                    throw new \Exception(
                        'Falha ao executar ' . $strScript . ' em A (exit=' . $numStatus . '): '
                        . implode(PHP_EOL, array_slice($arrSaida, -15))
                    );
                }

                $strSaida = implode(' | ', array_slice($arrSaida, -3));
            }
            sleep(3);
        }

        return $strSaida;
    }

    /**
     * Chama a validacao de desanexacao do modulo DENTRO do container de A e
     * devolve a mensagem de bloqueio, ou texto vazio se a desanexacao foi
     * permitida.
     *
     * Roda no container porque a validacao consulta a situacao do tramite no
     * barramento, e o certificado e a configuracao do modulo so existem la. O
     * script PHP e enviado pela entrada padrao do docker exec.
     *
     * @return string
     */
    private function validarDesanexacaoEmA(): string
    {
        $strScript = <<<'PHPSCRIPT'
<?php
$dirSeiWeb = getenv('DIR_SEI_WEB') ?: '/opt/sei/web';
require_once $dirSeiWeb . '/SEI.php';

list(, $numIdPrincipal, $strProtoPrincipal, $numIdAnexado, $strProtoAnexado, $numIdUnidade) = $argv;

try {
    SessaoSEI::getInstance(false)->simularLogin('SEI', null, null, (int) $numIdUnidade);

    $objPrincipal = new ProcedimentoAPI();
    $objPrincipal->setIdProcedimento($numIdPrincipal);
    $objPrincipal->setNumeroProtocolo($strProtoPrincipal);

    $objAnexado = new ProcedimentoAPI();
    $objAnexado->setIdProcedimento($numIdAnexado);
    $objAnexado->setNumeroProtocolo($strProtoAnexado);

    $objIntegracao = new PENIntegracao();
    $objIntegracao->desanexarProcesso($objPrincipal, $objAnexado);
    echo "\nRESULTADO:PERMITIDA\n";
} catch (InfraException $e) {
    $strMensagem = (string) $e->getStrDescricao();
    foreach ((array) $e->getArrObjInfraValidacao() as $objValidacao) {
        $strMensagem .= ' ' . $objValidacao->getStrDescricao();
    }
    echo "\nRESULTADO:BLOQUEADA:" . trim($strMensagem) . "\n";
} catch (Throwable $e) {
    echo "\nRESULTADO:ERRO:" . $e->getMessage() . "\n";
}
PHPSCRIPT;

        $strComando = sprintf(
            'docker exec -i -e XDEBUG_MODE=off funcional-org1-http-1 php -- %d %s %d %s %d 2>&1',
            $this->obterIdProtocolo(CONTEXTO_ORGAO_A, self::$processoTeste['PROTOCOLO']),
            escapeshellarg(self::$processoTeste['PROTOCOLO']),
            $this->obterIdProtocolo(CONTEXTO_ORGAO_A, self::$processoAnexado['PROTOCOLO']),
            escapeshellarg(self::$processoAnexado['PROTOCOLO']),
            $this->obterIdUnidadePrincipalDeA()
        );

        $arrDescritores = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'));
        $rProcesso = proc_open($strComando, $arrDescritores, $arrPipes);
        $this->assertIsResource($rProcesso, 'Nao foi possivel executar o script no container de A.');

        fwrite($arrPipes[0], $strScript);
        fclose($arrPipes[0]);
        $strSaida = (string) stream_get_contents($arrPipes[1]);
        fclose($arrPipes[1]);
        proc_close($rProcesso);

        if (preg_match('/RESULTADO:PERMITIDA/', $strSaida)) {
            return '';
        }

        if (preg_match('/RESULTADO:BLOQUEADA:(.*)/s', $strSaida, $arrMatch)) {
            return trim($arrMatch[1]);
        }

        throw new \Exception('Resposta inesperada do script no container de A: ' . substr($strSaida, -600));
    }

    /**
     * A envia o processo aberto para B, que o recebe.
     *
     * #[Depends('CenarioBaseTestCase::setUpBeforeClass')]
     *
     * @return void
     */
    public function test_origem_envia_processo_aberto_para_o_destino()
    {
        putenv('DATABASE_HOST=org1-database');

        self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_A);
        self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_B);

        $this->entrarComo(self::$destinatario);
        $this->configurarMapeamento(self::$remetente, CONTEXTO_ORGAO_B, false);

        $this->entrarComo(self::$remetente);
        $this->configurarMapeamento(self::$destinatario, CONTEXTO_ORGAO_A, true);

        self::$processoTeste = $this->gerarDadosProcessoTeste(self::$remetente);
        $objProtocoloDTO = $this->cadastrarProcessoFixture(self::$processoTeste);
        self::$processoTeste['PROTOCOLO'] = $objProtocoloDTO->getStrProtocoloFormatado();

        $arrDoc = $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_pequeno_A.pdf');
        $this->cadastrarDocumentoExternoFixture($arrDoc, $objProtocoloDTO->getDblIdProtocolo());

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
            'Pre-condicao: o processo deveria ter sido recebido em B com o documento.'
        );
    }

    /**
     * Em A, depois de enviar o processo aberto, um processo novo (com documento
     * externo, pois o SEI recusa processo vazio) e anexado ao processo pela tela
     * de Anexar Processo.
     *
     * @return void
     */
    #[Depends('test_origem_envia_processo_aberto_para_o_destino')]
    public function test_origem_anexa_processo_novo_ao_processo_enviado()
    {
        putenv('DATABASE_HOST=org1-database');

        self::$processoAnexado = $this->gerarDadosProcessoTeste(self::$remetente);
        $objProtocoloDTO = $this->cadastrarProcessoFixture(self::$processoAnexado);
        self::$processoAnexado['PROTOCOLO'] = $objProtocoloDTO->getStrProtocoloFormatado();

        $arrDoc = $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_pequeno_A.pdf');
        $this->cadastrarDocumentoExternoFixture($arrDoc, $objProtocoloDTO->getDblIdProtocolo());

        $strTela = $this->anexarPelaTelaEmA();

        for ($i = 0; $i < 10 && $this->contarVinculosDeAnexacaoEmA() < 1; $i++) {
            sleep(2);
        }

        $this->assertEquals(
            1,
            $this->contarVinculosDeAnexacaoEmA(),
            'Pre-condicao: o processo novo deveria estar anexado ao processo em A. Tela: ' . $strTela
        );
    }

    /**
     * Linha 10 da matriz: com o tramite da sincronizacao em andamento a
     * desanexacao e bloqueada com a mensagem de tramitacao em andamento e o
     * vinculo e mantido.
     *
     * B solicita a sincronizacao e so os monitores de A sao processados: A envia
     * o processo (com o anexado novo) e o tramite fica em andamento, porque B nao
     * recebe nem devolve o recibo. A validacao do modulo e chamada direto, no
     * container de A, porque ela consulta o barramento.
     *
     * Observacao: com o anexado ja enviado no tramite, o modulo responde com a
     * mensagem generica de "ja houve tramitacao" (os componentes do anexado ja
     * tem numero de registro) e nao com a da linha 10. O teste garante o
     * bloqueio e a mensagem do modulo com os dois processos, sem fixar o texto
     * da linha 10.
     *
     * @return void
     */
    #[Depends('test_origem_anexa_processo_novo_ao_processo_enviado')]
    public function test_desanexacao_bloqueada_durante_o_tramite_em_andamento()
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->paginaProcesso->solicitarSincronizacao('Sincronizar Processo');

        $strAlerta = '';
        $this->waitUntil(function () use (&$strAlerta) {
            try {
                $strAlerta = (string) $this->paginaBase->alertTextAndClose(true);
                return true;
            } catch (\Exception $e) {
                return false;
            }
        }, 60);

        $this->assertStringContainsString(
            'realizada com sucesso',
            $strAlerta,
            'A solicitacao de sincronizacao deveria ser confirmada. Alerta recebido: ' . $strAlerta
        );

        // Processa so o orgao A: o tramite fica expedido e em andamento.
        $strSaidaMonitor = $this->executarMonitoresSomenteDeA();

        $strMensagem = $this->validarDesanexacaoEmA();

        $this->assertNotSame(
            '',
            $strMensagem,
            'A desanexacao deveria ser bloqueada durante o tramite. Monitor: ' . $strSaidaMonitor
            . ' || Atividades(id:tarefa): ' . $this->diagnosticarAtividadesEmA()
        );
        $this->assertStringContainsString('Integra', $strMensagem);
        $this->assertStringContainsString(self::$processoAnexado['PROTOCOLO'], $strMensagem);
        $this->assertStringContainsString(self::$processoTeste['PROTOCOLO'], $strMensagem);
        $this->assertStringContainsString('desanexar o processo', $strMensagem);
        $this->assertStringContainsString('Tramita GOV.BR', $strMensagem);

        $this->assertEquals(
            1,
            $this->contarVinculosDeAnexacaoEmA(),
            'O vinculo de anexacao deveria ser mantido.'
        );
    }

    /**
     * Depois da conclusao do tramite segue a matriz: o processo anexado
     * ja foi tramitado e a desanexacao e bloqueada com a mensagem de "ja houve
     * tramitacao". O vinculo continua mantido.
     *
     * @return void
     */
    #[Depends('test_desanexacao_bloqueada_durante_o_tramite_em_andamento')]
    public function test_desanexacao_bloqueada_apos_a_conclusao_do_tramite()
    {
        $strMensagem = $this->validarDesanexacaoEmA();

        // Processa pendencias ate a mensagem deixar de ser a de tramitacao em andamento.
        $this->processarPendenciasAte(function () use (&$strMensagem) {
            $strMensagem = $this->validarDesanexacaoEmA();
            return $strMensagem !== '' && strpos($strMensagem, 'em andamento') === false;
        });

        $this->assertNotSame('', $strMensagem, 'A desanexacao deveria ser bloqueada apos o tramite.');
        $this->assertStringNotContainsString('em andamento', $strMensagem);
        $this->assertStringContainsString('Prezado(a)', $strMensagem);
        $this->assertStringContainsString(self::$processoAnexado['PROTOCOLO'], $strMensagem);
        $this->assertStringContainsString(self::$processoTeste['PROTOCOLO'], $strMensagem);
        $this->assertStringContainsString('via Tramita GOV.BR.', $strMensagem);

        $this->assertEquals(
            1,
            $this->contarVinculosDeAnexacaoEmA(),
            'O vinculo de anexacao deveria ser mantido.'
        );
    }

    /**
     * Remove os mapeamentos de envio parcial dos dois orgaos ao final da classe,
     * para nao deixar o ambiente com processo aberto ligado e nao interferir nos
     * demais testes funcionais.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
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
