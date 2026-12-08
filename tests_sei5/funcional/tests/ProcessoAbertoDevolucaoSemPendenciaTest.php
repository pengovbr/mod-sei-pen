<?php

use PHPUnit\Framework\Attributes\{Depends, Group};

/**
 * CT-07 (card #1302): devolucao de processo aberto sem tramite pendente.
 *
 * Cenario: ORG1 envia o processo mantendo-o aberto (CU-04) e o destino ORG2 ja
 * sincronizou tudo (CU-06), isto e, nao ha tramite nem sincronizacao pendente.
 * ORG2 inclui um documento e devolve o processo a ORG1.
 *
 * Resultado esperado (o que o teste afirma):
 *   - a devolucao e concluida, mesmo com ORG2 mapeando ORG1 com a flag
 *     sin_multiplos_orgaos = 'N' (so a ORIGEM tem 'S');
 *   - ORG1 passa a ver os documentos incluidos por ORG2 (3 no total).
 *
 * Caminho observado na reproducao manual: a devolucao passa por
 * SincronizacaoExpedirProcedimentoRN::sincronizar() (atividade "Pedido de
 * sincronizacao multiplos orgaos" no historico de ORG2), e nao por
 * ExpedirProcedimentoRN::expedirProcedimento() como a premissa da issue sugere.
 * O teste valida o RESULTADO e nao fixa o caminho interno. Ver
 * pen_procedimento_expedir.php (decisao enviarDireto) e o card #1230, que
 * removeu a exigencia da flag 'S' no destino.
 *
 * Arquivos distintos em cada documento, de proposito (ACH-03).
 *
 * Execution Groups
 * #[Group('execute_alone_group16')]
 */
class ProcessoAbertoDevolucaoSemPendenciaTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;
    public static $processoTeste;

    /**
     * Cria o Mapeamento de Envio Parcial para a contraparte e confere a flag.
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

        // O UPDATE nao reclama quando nao encontra linha: conferir a pre-condicao.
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
     * Sai do sistema nos dois orgaos (A e B).
     *
     * Se ja estava deslogado em algum deles, o erro e ignorado. Serve para
     * garantir que o proximo login comece de um estado limpo.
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
     * Troca de orgao: encerra as sessoes abertas e faz login no orgao informado.
     *
     * Usa os dados do contexto (URL, unidade, login e senha) montados por
     * definirContextoTeste(). Equivale a dizer "agora eu sou o orgao A" ou
     * "agora eu sou o orgao B".
     *
     * @param array $arrOrgao contexto do orgao (A ou B)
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
     * Abre o processo e so devolve quando a arvore terminou de montar
     * (espera por condicao, nao por relogio).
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
     * Estado da tela para diagnostico quando uma espera esgota.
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

    /**
     * Envio e devolucao sao sequencias de dois tramites; cada ciclo avanca alguns
     * status. Repete ate o EFEITO chegar (condicao consulta o banco).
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
     * Inclui um documento externo no processo de teste, direto no banco do orgao
     * informado (fixture, sem passar pela tela).
     *
     * Cada chamada deve usar um arquivo diferente, para nao cair em conteudo repetido.
     *
     * @param array  $arrOrgao        contexto do orgao dono do documento
     * @param string $strContextoBanco host do banco do orgao (org1-database ou org2-database)
     * @param string $strArquivo      nome do arquivo de teste (ex.: arquivo_pequeno_B.pdf)
     */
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
     * Conta documentos direto no banco do orgao (serve de condicao de espera).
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

    /**
     * Conta os documentos do processo de teste como o usuario ve na tela.
     *
     * Entra no orgao informado, abre o processo, espera a arvore carregar e conta
     * a lista de documentos. Devolve 0 se a lista nao vier. E a conferencia final
     * dos testes; para esperas use contarDocumentosNoBanco(), que e mais rapida.
     *
     * @param array $arrOrgao contexto do orgao a consultar
     * @return int quantidade de documentos visiveis na arvore do processo
     */
    private function contarDocumentos(array $arrOrgao): int
    {
        $this->entrarComo($arrOrgao);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $arrDocumentos = $this->paginaProcesso->listarDocumentos();

        return is_array($arrDocumentos) ? count($arrDocumentos) : 0;
    }

    /**
     * Passo 1 (CU-04): ORG1 envia mantendo o processo aberto.
     * Destino mapeia ORG1 com flag 'N'; so a origem tem 'S'.
     *
     * #[Depends('CenarioBaseTestCase::setUpBeforeClass')]
     */
    public function test_enviar_processo_aberto_para_o_destino()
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

        $arrDoc1 = $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_pequeno_A.pdf');
        $this->cadastrarDocumentoExternoFixture($arrDoc1, $objProtocoloDTO->getDblIdProtocolo());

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
            $this->contarDocumentos(self::$destinatario),
            'CT-07: o destino deveria exibir o documento enviado.'
        );
    }

    /**
     * Passo 2 (CU-06): documento novo da origem chega por sincronizacao.
     * Ao fim nao ha tramite nem sincronizacao pendente entre os orgaos.
     */
    #[Depends('test_enviar_processo_aberto_para_o_destino')]
    public function test_destino_sincroniza_e_fica_sem_pendencia()
    {
        $this->incluirDocumentoExterno(self::$remetente, 'org1-database', 'arquivo_pequeno_B.pdf');

        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->solicitarSincronizacaoEConfirmar();

        putenv('DATABASE_HOST=org1-database');
        $this->processarPendenciasAte(function () {
            return $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B) === 2;
        });

        $this->assertEquals(
            2,
            $this->contarDocumentos(self::$destinatario),
            'Pre-condicao CT-07: o destino deveria estar sincronizado com 2 documentos.'
        );
    }

    /**
     * Passo 3 (CT-07): destino sem pendencia inclui documento e devolve.
     * A origem deve receber os documentos incluidos pelo destino.
     */
    #[Depends('test_destino_sincroniza_e_fica_sem_pendencia')]
    public function test_ct07_devolver_processo_aberto_sem_tramite_pendente()
    {
        $this->incluirDocumentoExterno(self::$destinatario, 'org2-database', 'arquivo_pequeno_C.pdf');

        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);

        // Tela de devolucao em modo multiplos orgaos: destino fixo.
        $this->tramitarProcessoExternamenteMultiplosOrgaoDestinatario(true);

        putenv('DATABASE_HOST=org1-database');
        $this->processarPendenciasAte(function () {
            return $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_A) === 3;
        });

        $this->assertEquals(
            3,
            $this->contarDocumentos(self::$remetente),
            'CT-07: a origem deveria receber os documentos incluidos pelo destino na devolucao.'
        );
    }

    /**
     * Deixa o ambiente neutro: a flag sobrevive a classe e faria os testes
     * seguintes tramitarem em modo multiplos orgaos sem pedir.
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
