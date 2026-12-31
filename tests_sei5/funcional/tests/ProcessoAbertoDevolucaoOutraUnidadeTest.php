<?php

use PHPUnit\Framework\Attributes\{Depends, Group};

/**
 * CT-17 (#1224): devolucao de processo aberto com o andamento concluido na
 * unidade receptora do envio interno.
 *
 * Pre-condicoes do card: o processo esta aberto no orgao B, foi enviado para
 * outra unidade de B e foi concluido nessa unidade receptora. A unidade que
 * continua com o andamento aberto devolve o processo ao orgao de origem.
 *
 * Esperado: a devolucao conclui e o log de erros nao traz as mensagens
 * "esta bloqueado" nem "nao possui andamento aberto".
 *
 * Cenario:
 *   1. A envia o processo aberto para B (mapeamento de Envio Parcial com a
 *      flag de multiplos orgaos ligada em A);
 *   2. em B, a unidade principal envia o processo para outra unidade de B
 *      mantendo-o aberto, e a unidade receptora o conclui;
 *   3. a unidade principal de B, que ainda tem o andamento aberto, devolve
 *      para A. A prova de que a devolucao concluiu e o documento novo ter
 *      chegado em A.
 *
 * Execution Groups
 * #[Group('execute_alone_group19')]
 */
class ProcessoAbertoDevolucaoOutraUnidadeTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;
    public static $processoTeste;

    /** Sigla da outra unidade de B, escolhida no banco entre as que nao sao a principal. */
    public static $strSiglaOutraUnidade;

    /** Maior id de infra_log de cada orgao antes do cenario, para ler so os erros dele. */
    public static $arrIdLogInicial = array();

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
        $this->assertSame(
            $bolAtivar ? 'S' : 'N',
            $arrFlag[0]['SIN_MULTIPLOS_ORGAOS'] ?? null,
            'Pre-condicao: flag de multiplos orgaos nao gravada no contexto ' . $strContexto . '.'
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
     * Processa pendencias ate a condicao ser atendida ou o erro de bloqueio ou de
     * andamento aberto aparecer no log de qualquer dos orgaos. Parar no erro
     * evita gastar todos os ciclos numa devolucao que ja falhou.
     *
     * @param callable $fnCondicao   Condicao de parada por sucesso.
     * @param int      $numCiclosMax Maximo de ciclos de processamento.
     *
     * @return void
     */
    private function processarPendenciasAte(callable $fnCondicao, int $numCiclosMax = 45): void
    {
        for ($i = 0; $i < $numCiclosMax; $i++) {
            $this->executarTramitarPendenciasSimples();

            try {
                if ($fnCondicao() || $this->descreverErros() !== '') {
                    return;
                }
            } catch (\Exception $e) {
                // segue para o proximo ciclo
            }

            sleep(3);
        }
    }

    /**
     * Devolve o id do processo de teste no banco do contexto.
     *
     * @param string $strContexto Contexto do banco do orgao.
     *
     * @return int
     */
    private function obterIdProtocolo(string $strContexto): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arr = $objBanco->query(
            'select id_protocolo from protocolo where protocolo_formatado = ?',
            array(self::$processoTeste['PROTOCOLO'])
        );
        $this->assertNotEmpty($arr, 'Processo nao encontrado no contexto ' . $strContexto . '.');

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
     * Conta os andamentos ainda abertos (sem data de conclusao) do processo de
     * teste em uma unidade.
     *
     * @param string $strContexto Contexto do banco do orgao.
     * @param string $strSigla    Sigla da unidade.
     *
     * @return int
     */
    private function contarAndamentosAbertosNaUnidade(string $strContexto, string $strSigla): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arr = $objBanco->query(
            'select count(*) as total from atividade
              where id_protocolo = ?
                and id_unidade = (select id_unidade from unidade where sigla = ?)
                and dth_conclusao is null',
            array($this->obterIdProtocolo($strContexto), $strSigla)
        );

        return empty($arr) ? 0 : (int) $arr[0]['TOTAL'];
    }

    /**
     * Escolhe no banco de B uma unidade diferente da principal, para receber o
     * envio interno. As constantes da unidade secundaria de B nao vem
     * configuradas no phpunit.xml.
     *
     * @param string $strContexto       Contexto do banco do orgao.
     * @param string $strSiglaPrincipal Sigla da unidade principal.
     *
     * @return string
     */
    private function obterSiglaOutraUnidade(string $strContexto, string $strSiglaPrincipal): string
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arr = $objBanco->query(
            'select sigla from unidade where sigla <> ? order by id_unidade',
            array($strSiglaPrincipal)
        );
        $this->assertNotEmpty($arr, 'Pre-condicao: nao ha outra unidade no contexto ' . $strContexto . '.');

        return (string) $arr[0]['SIGLA'];
    }

    /**
     * Registra o maior id de infra_log do orgao, para ler so o que for gravado
     * a partir do cenario.
     *
     * @param string $strContexto Contexto do banco do orgao.
     *
     * @return void
     */
    private function registrarIdLogInicial(string $strContexto): void
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arr = $objBanco->query('select max(id_infra_log) as maximo from infra_log', array());
        self::$arrIdLogInicial[$strContexto] = (int) ($arr[0]['MAXIMO'] ?? 0);
    }

    /**
     * Le do log de erros, desde o inicio do cenario, a primeira mensagem de
     * processo bloqueado ou de processo sem andamento aberto.
     *
     * @param string $strContexto Contexto do banco do orgao.
     *
     * @return string|null
     */
    private function obterErroBloqueioOuAndamento(string $strContexto): ?string
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arr = $objBanco->query(
            "select texto_log from infra_log
              where id_infra_log > ? and sta_tipo = 'E'
                and (texto_log like '%bloquead%' or texto_log like '%possui andamento aberto%')",
            array(self::$arrIdLogInicial[$strContexto] ?? 0)
        );

        return empty($arr) ? null : substr((string) $arr[0]['TEXTO_LOG'], 0, 500);
    }

    /**
     * Resume os erros de bloqueio ou de andamento aberto dos dois orgaos, para
     * aparecerem na mensagem de falha.
     *
     * @return string
     */
    private function descreverErros(): string
    {
        $strRetorno = '';
        foreach (array(CONTEXTO_ORGAO_A, CONTEXTO_ORGAO_B) as $strContexto) {
            $strErro = $this->obterErroBloqueioOuAndamento($strContexto);
            if ($strErro !== null) {
                $strRetorno .= ' Log ' . $strContexto . ': ' . $strErro;
            }
        }

        return $strRetorno;
    }

    /**
     * Inclui um documento externo no processo de teste, na unidade principal do
     * orgao informado. O DATABASE_HOST e restaurado ao valor anterior ao fim.
     *
     * @param array  $arrOrgao     Dados do contexto do orgao.
     * @param string $strHostBanco Host do banco do orgao.
     * @param string $strArquivo   Nome do arquivo de teste.
     *
     * @return void
     */
    private function incluirDocumentoExterno(array $arrOrgao, string $strHostBanco, string $strArquivo): void
    {
        $strHostAnterior = getenv('DATABASE_HOST');
        putenv('DATABASE_HOST=' . $strHostBanco);
        try {
            $arrDados = $this->gerarDadosDocumentoExternoTeste($arrOrgao, $strArquivo);
            $objProtocoloDTO = $this->consultarProcessoFixture(
                self::$processoTeste['PROTOCOLO'],
                ProtocoloRN::$TP_PROCEDIMENTO
            );
            $this->cadastrarDocumentoExternoFixture($arrDados, $objProtocoloDTO->getDblIdProtocolo());
        } finally {
            putenv('DATABASE_HOST=' . $strHostAnterior);
        }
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
        self::$strSiglaOutraUnidade = $this->obterSiglaOutraUnidade(
            CONTEXTO_ORGAO_B,
            self::$destinatario['SIGLA_UNIDADE']
        );

        $this->registrarIdLogInicial(CONTEXTO_ORGAO_A);
        $this->registrarIdLogInicial(CONTEXTO_ORGAO_B);

        $this->entrarComo(self::$destinatario);
        $this->configurarMapeamento(self::$remetente, CONTEXTO_ORGAO_B, false);

        $this->entrarComo(self::$remetente);
        $this->configurarMapeamento(self::$destinatario, CONTEXTO_ORGAO_A, true);

        self::$processoTeste = $this->gerarDadosProcessoTeste(self::$remetente);
        $objProtocoloDTO = $this->cadastrarProcessoFixture(self::$processoTeste);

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
            'Pre-condicao: o destino deveria ter recebido o processo.'
        );
    }

    /**
     * Em B, a unidade principal envia o processo para outra unidade mantendo-o
     * aberto, e a unidade receptora o conclui. A principal segue com o
     * andamento aberto.
     *
     * @return void
     */
    #[Depends('test_origem_envia_processo_aberto_para_o_destino')]
    public function test_destino_envia_para_outra_unidade_e_a_receptora_conclui()
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->tramitarProcessoInternamente(self::$strSiglaOutraUnidade, true);

        $this->selecionarUnidadeInterna(self::$strSiglaOutraUnidade);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->paginaProcesso->concluirProcesso();
        sleep(2);

        $this->assertEquals(
            0,
            $this->contarAndamentosAbertosNaUnidade(CONTEXTO_ORGAO_B, self::$strSiglaOutraUnidade),
            'Pre-condicao: o processo deveria estar concluido na unidade receptora.'
        );
        $this->assertGreaterThanOrEqual(
            1,
            $this->contarAndamentosAbertosNaUnidade(CONTEXTO_ORGAO_B, self::$destinatario['SIGLA_UNIDADE']),
            'Pre-condicao: a unidade principal deveria manter o andamento aberto.'
        );
    }

    /**
     * A unidade principal de B, que tem o andamento aberto, devolve o processo
     * para A. A devolucao deve concluir, sem mensagens de bloqueio nem de
     * andamento aberto no log.
     *
     * @return void
     */
    #[Depends('test_destino_envia_para_outra_unidade_e_a_receptora_conclui')]
    public function test_unidade_com_andamento_aberto_devolve_sem_erro_de_bloqueio()
    {
        $this->incluirDocumentoExterno(self::$destinatario, 'org2-database', 'arquivo_pequeno_C.pdf');

        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->tramitarProcessoExternamenteMultiplosOrgaoDestinatario(true);

        $this->processarPendenciasAte(function () {
            return $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_A) === 2;
        });

        $strErros = $this->descreverErros();
        $this->assertEquals(
            2,
            $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_A),
            'A devolucao nao foi recebida na origem.' . $strErros
        );

        $this->assertSame(
            '',
            $strErros,
            'O log nao deveria ter mensagem de bloqueio nem de andamento aberto.'
        );
    }

    /**
     * Remove os mapeamentos de Envio Parcial criados pelo cenario nos dois orgaos.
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
