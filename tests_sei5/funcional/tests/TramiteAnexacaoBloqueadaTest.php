<?php

use PHPUnit\Framework\Attributes\{Depends, Group};

/**
 * CT-18 (#1112): anexacao bloqueada por tramite.
 *
 * O modulo nao deixa anexar a outro processo um processo que tem tramite
 * externo em andamento ou ja concluido com sucesso para outro orgao.
 *
 * Esperado pelo card:
 *   a) tramite em andamento: mensagem "Tramita GOV.BR: O processo [n] nao pode
 *      ser anexado ao processo [n] pois encontra-se com tramitacao em andamento
 *      para outro orgao.";
 *   b) tramite concluido com sucesso: mensagem "... pois ja foi tramitado, com
 *      sucesso, para outro orgao.";
 *   c) a anexacao nao ocorre.
 *
 * Os processos sao enviados em modo aberto (Mapeamento de Envio Parcial do
 * orgao A com a flag de multiplos orgaos ligada). Em envio normal o processo
 * fica bloqueado e o proprio SEI recusa a anexacao antes de o modulo validar,
 * com a mensagem "Processo ... esta bloqueado". Em modo aberto o processo segue
 * desbloqueado e a validacao do modulo e que responde.
 *
 * Cenario:
 *   1. prepara os mapeamentos e tres processos em A: o principal, que recebe a
 *      anexacao, e dois a anexar, cada um com um documento externo;
 *   2. envia um deles para B sem processar pendencias, deixando o tramite em
 *      andamento, e tenta anexa-lo ao principal pela tela;
 *   3. envia o outro para B processando pendencias ate o destino receber, de
 *      modo que o tramite conclui, e tenta anexa-lo ao principal pela tela.
 *
 * Em ambos os casos confere a mensagem na tela e que nao surgiu vinculo de
 * anexacao entre os processos no banco do orgao A.
 *
 * Execution Groups
 * #[Group('execute_alone_group20')]
 */
class TramiteAnexacaoBloqueadaTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;

    /** Processo que receberia a anexacao (nunca e enviado). */
    public static $processoPrincipal;

    /** Processo a anexar cujo tramite fica em andamento. */
    public static $processoEmAndamento;

    /** Processo a anexar cujo tramite conclui com sucesso. */
    public static $processoConcluido;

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
     * Cadastra por fixture um processo em A, com ou sem documento externo, e
     * devolve os dados de teste com o protocolo formatado preenchido.
     *
     * @param bool $bolComDocumento Indica se inclui um documento externo.
     *
     * @return array
     */
    private function cadastrarProcessoEmA(bool $bolComDocumento): array
    {
        $arrProcesso = $this->gerarDadosProcessoTeste(self::$remetente);
        $objProtocoloDTO = $this->cadastrarProcessoFixture($arrProcesso);
        $arrProcesso['PROTOCOLO'] = $objProtocoloDTO->getStrProtocoloFormatado();

        if ($bolComDocumento) {
            $arrDoc = $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_pequeno_A.pdf');
            $this->cadastrarDocumentoExternoFixture($arrDoc, $objProtocoloDTO->getDblIdProtocolo());
        }

        return $arrProcesso;
    }

    /**
     * Envia o processo informado de A para B em modo aberto.
     *
     * @param array $arrProcesso          Dados do processo a enviar.
     * @param bool  $bolProcessarPendencias Se false, nao roda o monitor e o tramite fica em andamento.
     *
     * @return void
     */
    private function enviarEmModoAberto(array $arrProcesso, bool $bolProcessarPendencias): void
    {
        $this->entrarComo(self::$remetente);
        $this->abrirProcessoEAguardarArvore($arrProcesso['PROTOCOLO']);
        $this->tramitarProcessoExternamente(
            $arrProcesso['PROTOCOLO'],
            self::$destinatario['REP_ESTRUTURAS'],
            self::$destinatario['NOME_UNIDADE'],
            self::$destinatario['SIGLA_UNIDADE_HIERARQUIA'],
            false,
            null,
            PEN_WAIT_TIMEOUT,
            $bolProcessarPendencias,
            true
        );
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
     * Conta os documentos de um processo no banco do contexto.
     *
     * @param string $strContexto  Contexto do banco do orgao.
     * @param string $strProtocolo Protocolo formatado do processo.
     *
     * @return int
     */
    private function contarDocumentosNoBanco(string $strContexto, string $strProtocolo): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arr = $objBanco->query(
            'select count(*) as total from documento
              where id_procedimento = (select id_protocolo from protocolo where protocolo_formatado = ?)',
            array($strProtocolo)
        );

        return empty($arr) ? 0 : (int) $arr[0]['TOTAL'];
    }

    /**
     * Conta os vinculos de anexacao entre o processo principal e o processo
     * anexado no banco de A.
     *
     * @param string $strProtocoloPrincipal Protocolo formatado do processo principal.
     * @param string $strProtocoloAnexado   Protocolo formatado do processo anexado.
     *
     * @return int
     */
    private function contarVinculosDeAnexacao(string $strProtocoloPrincipal, string $strProtocoloAnexado): int
    {
        $objBanco = new DatabaseUtils(CONTEXTO_ORGAO_A);
        $arr = $objBanco->query(
            'select count(*) as total from rel_protocolo_protocolo
              where id_protocolo_1 = (select id_protocolo from protocolo where protocolo_formatado = ?)
                and id_protocolo_2 = (select id_protocolo from protocolo where protocolo_formatado = ?)',
            array($strProtocoloPrincipal, $strProtocoloAnexado)
        );

        return empty($arr) ? 0 : (int) $arr[0]['TOTAL'];
    }

    /**
     * Tenta anexar um processo ao principal pela tela de Anexar Processo e
     * devolve o texto exibido depois da tentativa.
     *
     * @param string $strProtocoloPrincipal Protocolo do processo que receberia a anexacao.
     * @param string $strProtocoloAnexado   Protocolo do processo a anexar.
     *
     * @return string
     */
    private function tentarAnexarPelaTela(string $strProtocoloPrincipal, string $strProtocoloAnexado): string
    {
        $this->entrarComo(self::$remetente);
        $this->abrirProcessoEAguardarArvore($strProtocoloPrincipal);
        $this->paginaProcesso->navegarParaAnexarProcesso();

        $this->paginaBase->elById('txtProtocolo')->sendKeys($strProtocoloAnexado);
        $this->paginaBase->elById('btnPesquisar')->click();
        sleep(2);
        $this->paginaBase->elById('sbmAnexar')->click();
        $this->paginaBase->alertTextAndClose();

        $strTexto = '';
        $this->waitUntil(function () use (&$strTexto) {
            try {
                $this->paginaBase->frame(null);
                $this->paginaBase->frame('ifrConteudoVisualizacao');
                $this->paginaBase->frame('ifrVisualizacao');
                $strTexto = (string) $this->paginaBase->elByCss('body')->getText();
                return strpos($strTexto, 'Tramita GOV.BR') !== false ? true : null;
            } catch (\Exception $e) {
                return null;
            }
        }, PEN_WAIT_TIMEOUT);

        return $strTexto;
    }

    /**
     * Prepara os mapeamentos de Envio Parcial e cadastra em A o processo
     * principal e os dois processos a anexar.
     *
     * #[Depends('CenarioBaseTestCase::setUpBeforeClass')]
     *
     * @return void
     */
    public function test_prepara_mapeamentos_e_processos_em_A()
    {
        putenv('DATABASE_HOST=org1-database');

        self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_A);
        self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_B);

        $this->entrarComo(self::$destinatario);
        $this->configurarMapeamento(self::$remetente, CONTEXTO_ORGAO_B, false);

        $this->entrarComo(self::$remetente);
        $this->configurarMapeamento(self::$destinatario, CONTEXTO_ORGAO_A, true);

        self::$processoPrincipal = $this->cadastrarProcessoEmA(false);
        self::$processoEmAndamento = $this->cadastrarProcessoEmA(true);
        self::$processoConcluido = $this->cadastrarProcessoEmA(true);

        $this->assertNotEmpty(self::$processoPrincipal['PROTOCOLO']);
        $this->assertNotEmpty(self::$processoEmAndamento['PROTOCOLO']);
        $this->assertNotEmpty(self::$processoConcluido['PROTOCOLO']);
    }

    /**
     * Caso (a): com o tramite em andamento a anexacao e recusada com a
     * mensagem de tramitacao em andamento e o vinculo nao e criado.
     *
     * @return void
     */
    #[Depends('test_prepara_mapeamentos_e_processos_em_A')]
    public function test_anexacao_bloqueada_com_tramite_em_andamento()
    {
        $this->enviarEmModoAberto(self::$processoEmAndamento, false);

        $strTexto = $this->tentarAnexarPelaTela(
            self::$processoPrincipal['PROTOCOLO'],
            self::$processoEmAndamento['PROTOCOLO']
        );

        $this->assertStringContainsString(
            'Tramita GOV.BR: O processo ' . self::$processoEmAndamento['PROTOCOLO'],
            $strTexto
        );
        $this->assertStringContainsString(
            'ser anexado ao processo ' . self::$processoPrincipal['PROTOCOLO'],
            $strTexto
        );
        $this->assertStringContainsString('andamento para outro', $strTexto);
        $this->assertStringNotContainsString('com sucesso, para outro', $strTexto);

        $this->assertEquals(
            0,
            $this->contarVinculosDeAnexacao(
                self::$processoPrincipal['PROTOCOLO'],
                self::$processoEmAndamento['PROTOCOLO']
            ),
            'A anexacao nao deveria ter ocorrido com o tramite em andamento.'
        );
    }

    /**
     * Caso (b): com o tramite concluido com sucesso a anexacao e recusada com a
     * mensagem de ja tramitado e o vinculo nao e criado.
     *
     * @return void
     */
    #[Depends('test_anexacao_bloqueada_com_tramite_em_andamento')]
    public function test_anexacao_bloqueada_com_tramite_concluido()
    {
        $this->enviarEmModoAberto(self::$processoConcluido, true);

        $this->processarPendenciasAte(function () {
            return $this->contarDocumentosNoBanco(
                CONTEXTO_ORGAO_B,
                self::$processoConcluido['PROTOCOLO']
            ) === 1;
        });

        $this->assertEquals(
            1,
            $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B, self::$processoConcluido['PROTOCOLO']),
            'Pre-condicao: o destino deveria ter recebido o processo.'
        );

        // Mais um ciclo para o remetente receber o recibo e concluir o tramite.
        $this->executarTramitarPendenciasSimples();

        $strTexto = $this->tentarAnexarPelaTela(
            self::$processoPrincipal['PROTOCOLO'],
            self::$processoConcluido['PROTOCOLO']
        );

        $this->assertStringContainsString(
            'Tramita GOV.BR: O processo ' . self::$processoConcluido['PROTOCOLO'],
            $strTexto
        );
        $this->assertStringContainsString(
            'ser anexado ao processo ' . self::$processoPrincipal['PROTOCOLO'],
            $strTexto
        );
        $this->assertStringContainsString('com sucesso, para outro', $strTexto);
        $this->assertStringNotContainsString('andamento para outro', $strTexto);

        $this->assertEquals(
            0,
            $this->contarVinculosDeAnexacao(
                self::$processoPrincipal['PROTOCOLO'],
                self::$processoConcluido['PROTOCOLO']
            ),
            'A anexacao nao deveria ter ocorrido com o tramite concluido.'
        );
    }
}
