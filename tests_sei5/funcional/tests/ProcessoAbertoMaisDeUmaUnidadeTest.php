<?php

use PHPUnit\Framework\Attributes\{Depends, Group};

/**
 * CT-05: sincronizacao e envio bloqueados com processo aberto em mais de uma unidade.
 *
 * Origem (ORG1): processo aberto em TESTE e TESTE_1_1 nao pode ser enviado.
 * Destino (ORG2): recebe o processo aberto e sincronizado na unidade mapeada (TESTE),
 * envia internamente para TESTE_1_1 mantendo aberto e nao pode sincronizar nem devolver.
 *
 * Execution Groups
 * #[Group('execute_alone_group9')]
 */
class ProcessoAbertoMaisDeUmaUnidadeTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;
    public static $processoTeste;

    /**
     * Unidade interna usada nos dois orgaos. O script de cenario cria as mesmas
     * unidades em ORG1 e ORG2, e CONTEXTO_ORGAO_B nao define unidade secundaria.
     */
    private function unidadeInterna(): string
    {
        return self::$remetente['SIGLA_UNIDADE_SECUNDARIA'];
    }

    /**
     * Cria o Mapeamento de Envio Parcial para a contraparte.
     * A flag de multiplos orgaos so vale para quem origina o envio aberto (ORG1).
     * 
     * Configurar alguns parametros do modulo Tramita GOV.BR
     *  
     * 1 -  Administração -> Tramita GOV.BR -> Parâmetros de configuração
     *  a.Repositório de Estruturas do Órgão: RE CGSIS
     *  b.Unidade SEI para Representação de Órgãos Externos: TESTE_1_2
     * 
     * 2 - Administração -> Tramita GOV.BR -> Mapeamento de Unidades -> Cadastrar
     *  a.Unidades - SEI ABC: TESTE - Unidade de Teste 1
     *  b.Unidades do Tramita GOV.BR (Estruturas Organizacionais): Orgão 1
     *  c.Restringir às Estruturas Organizacionais: RE CGSIS
     *  d.Restringir às Unidades: Orgão 2
     * 
     * 3 - Administração -> Tramita GOV.BR -> Mapeamento de Envio Parcial -> NOVO
     *  a. Repositório de Estruturas Organizacionais: RE CGSIS
     *  b. Órgão : orgão 2
     *  c. Habilitar a opção de manter o processo aberto na unidade selecionada: checado (para aparecer esta opção necessário preencher arquivo abaixo)
     *   - modulos/mod-sei-pen/tests_sei5/funcional/assets/config/ConfiguracaoModPEN.php, atualizar EnvioMultiplosOrgaos com os IDs definidos no phpunit.xml:
     */
    private function configurarMapeamento(array $arrContrapartida, string $strContexto, bool $bolMultiplosOrgaos): void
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
            array($bolMultiplosOrgaos ? 'S' : 'N', $arrContrapartida['ID_ESTRUTURA'])
        );

        // O update nao falha quando a tela nao gravou o mapeamento.
        $arrFlag = $objBanco->query(
            'select sin_multiplos_orgaos from md_pen_envio_comp_digitais where id_unidade_pen = ?',
            array($arrContrapartida['ID_ESTRUTURA'])
        );
        $this->assertNotEmpty(
            $arrFlag,
            'Pre-condicao: mapeamento de envio parcial nao gravado no contexto ' . $strContexto . '.'
        );
        $this->assertEquals($bolMultiplosOrgaos ? 'S' : 'N', trim((string) $arrFlag[0]['SIN_MULTIPLOS_ORGAOS']));
    }

    private function entrarComo(array $arrOrgao): void
    {
        foreach (array(CONTEXTO_ORGAO_A_URL, CONTEXTO_ORGAO_B_URL) as $strUrl) {
            try {
                $this->url($strUrl);
                $this->sairSistema();
            } catch (\Exception $e) {
                // ja estava deslogado neste orgao
            }
        }

        $this->acessarSistema($arrOrgao['URL'], $arrOrgao['SIGLA_UNIDADE'], $arrOrgao['LOGIN'], $arrOrgao['SENHA']);
    }

    private function logOutSistema(): void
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

    private function contarDocumentosNoBanco(string $strContexto, string $strProtocolo): int
    {

    $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select count(*) as total from documento
              where id_procedimento = (select id_protocolo from protocolo where protocolo_formatado = ?)',
            array($strProtocolo)
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    /**
     * Aciona o envio externo e devolve o texto do bloqueio.
     * A validacao pode voltar como alerta ou na janela de progresso do envio.
     */
    private function tentarEnvioExterno(bool $bolInformarDestino): string
    {
        $this->paginaProcesso->navegarParaTramitarProcesso();

        // Na devolucao (destino) o orgao de destino ja vem fixo na tela.
        if ($bolInformarDestino) {
            $this->paginaTramitar->repositorio(self::$destinatario['REP_ESTRUTURAS']);
            $this->paginaTramitar->unidade(self::$destinatario['NOME_UNIDADE'], self::$destinatario['SIGLA_UNIDADE_HIERARQUIA']);
            $this->paginaTramitar->selecionarMultiplosOrgaos();
        }

        $this->paginaTramitar->tramitar();

        try {
            $strAlerta = $this->paginaTramitar->alertTextAndClose(true);
            if ($strAlerta !== null) {
                return $strAlerta;
            }
        } catch (\Exception $e) {
            // sem alerta: o resultado vem na janela de progresso
        }

        $strTexto = '';
        try {
            $this->waitUntil(function () use (&$strTexto) {
                try {
                    $this->paginaTramitar->frame('ifrEnvioProcesso');
                    $strTexto = $this->paginaTramitar->elByCss('body')->getText();
                } catch (\Exception $e) {
                    return false;
                } finally {
                    try {
                        $this->paginaTramitar->frame(null);
                        $this->paginaTramitar->frame('ifrConteudoVisualizacao');
                        $this->paginaTramitar->frame('ifrVisualizacao');
                    } catch (\Exception $e) {
                    }
                }

                return strpos($strTexto, 'mais de uma unidade') !== false
                    || strpos($strTexto, 'finalizado com sucesso') !== false;
            }, 120);
        } catch (\Exception $e) {
            // devolve o que foi lido para a mensagem de falha da assercao
        }

        return $strTexto;
    }

    /**
     * Mapeamentos de envio parcial nos dois orgaos.
     *
     * #[Depends('CenarioBaseTestCase::setUpBeforeClass')]
     * 
     * Ponto de partida do teste. 
     * Primeiro método a ser executado, quando o comando 'make test-funcional teste=ProcessoAbertoMaisDeUmaUnidadeTest'.
     * 
     * Configura os mapeamentos de envio parcial para os orgaos envolvidos no teste.
     * 
     */
    public function test_configurar_mapeamentos_envio_parcial()
    {
        self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_A);
        self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_B);

        // Destino sem a flag: quem recebe so devolve para a origem.
        $this->entrarComo(self::$destinatario);
        $this->configurarMapeamento(self::$remetente, CONTEXTO_ORGAO_B, false);

        $this->entrarComo(self::$remetente);
        $this->configurarMapeamento(self::$destinatario, CONTEXTO_ORGAO_A, true);

        $this->logOutSistema();
    }

    /**
     * Origem: processo aberto em duas unidades do ORG1 nao pode ser enviado.
     */
    #[Depends('test_configurar_mapeamentos_envio_parcial')]
    public function test_origem_nao_envia_processo_aberto_em_mais_de_uma_unidade()
    {
        putenv('DATABASE_HOST=org1-database');

        $arrProcesso = $this->gerarDadosProcessoTeste(self::$remetente);
        $objProtocoloDTO = $this->cadastrarProcessoFixture($arrProcesso);
        $arrDocumento = $this->gerarDadosDocumentoInternoTeste(self::$remetente);
        $this->cadastrarDocumentoInternoFixture($arrDocumento, $objProtocoloDTO->getDblIdProtocolo());

        $this->entrarComo(self::$remetente);
        $this->abrirProcessoEAguardarArvore($arrProcesso['PROTOCOLO']);
        $this->tramitarProcessoInternamente($this->unidadeInterna(), true);

        $this->entrarComo(self::$remetente);
        $this->abrirProcessoEAguardarArvore($arrProcesso['PROTOCOLO']);
        $strResultado = $this->tentarEnvioExterno(true);

        $this->assertStringContainsString(
            'mais de uma unidade',
            $strResultado,
            'O envio da origem deveria ser bloqueado com o processo aberto em mais de uma unidade.'
        );
        $this->assertStringContainsString(self::$remetente['SIGLA_UNIDADE'], $strResultado);
        $this->assertStringContainsString($this->unidadeInterna(), $strResultado);
        $this->assertEquals(
            0,
            $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B, $arrProcesso['PROTOCOLO']),
            'O processo bloqueado nao deveria chegar ao destino.'
        );
    }

    /**
     * Cenario do destino: ORG1 envia aberto e sincronizado; ORG2 recebe e
     * envia internamente mantendo o processo aberto nas duas unidades.
     */
    #[Depends('test_origem_nao_envia_processo_aberto_em_mais_de_uma_unidade')]
    public function test_destino_abre_processo_recebido_em_mais_de_uma_unidade()
    {
        putenv('DATABASE_HOST=org1-database');

        self::$processoTeste = $this->gerarDadosProcessoTeste(self::$remetente);
        $objProtocoloDTO = $this->cadastrarProcessoFixture(self::$processoTeste);
        $arrDocumento = $this->gerarDadosDocumentoInternoTeste(self::$remetente);
        $this->cadastrarDocumentoInternoFixture($arrDocumento, $objProtocoloDTO->getDblIdProtocolo());

        $this->entrarComo(self::$remetente);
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

        // Recebimento depende das pendencias do barramento; espera pelo efeito no banco.
        for ($i = 0; $i < 45 && $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B, self::$processoTeste['PROTOCOLO']) < 1; $i++) {
            $this->executarTramitarPendenciasSimples();
            sleep(3);
        }
        $this->assertEquals(
            1,
            $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B, self::$processoTeste['PROTOCOLO']),
            'Pre-condicao: o processo nao chegou ao destino.'
        );

        // Nao tramitar a partir da unidade de recebimento: ela conclui o processo.
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->tramitarProcessoInternamente($this->unidadeInterna(), true);
    }

    /**
     * Destino: a sincronizacao e bloqueada com a mensagem de processo aberto em mais de uma unidade.
     */
    #[Depends('test_destino_abre_processo_recebido_em_mais_de_uma_unidade')]
    public function test_destino_nao_sincroniza_processo_aberto_em_mais_de_uma_unidade()
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);

        $this->assertTrue(
            $this->paginaProcesso->validarBotaoExiste('Sincronizar Processo'),
            'Pre-condicao: a unidade que recebeu deveria exibir o botao Sincronizar Processo.'
        );
        $this->paginaProcesso->solicitarSincronizacao('Sincronizar Processo');
        $strAlerta = (string) $this->paginaBase->alertTextAndClose(true);

        $this->assertStringContainsString(
            'mais de uma unidade',
            $strAlerta,
            'A sincronizacao deveria ser bloqueada com o processo aberto em mais de uma unidade.'
        );
        $this->assertStringContainsString('Conclua o processo nas demais unidades', $strAlerta);
        $this->assertStringContainsString(self::$destinatario['SIGLA_UNIDADE'], $strAlerta);
        $this->assertStringContainsString($this->unidadeInterna(), $strAlerta);
    }

    /**
     * Destino: o envio de volta para a origem e bloqueado pelo mesmo motivo.
     */
    #[Depends('test_destino_nao_sincroniza_processo_aberto_em_mais_de_uma_unidade')]
    public function test_destino_nao_devolve_processo_aberto_em_mais_de_uma_unidade()
    {
        $numDocumentosOrigem = $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_A, self::$processoTeste['PROTOCOLO']);

        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $strResultado = $this->tentarEnvioExterno(false);

        $this->assertStringContainsString(
            'mais de uma unidade',
            $strResultado,
            'A devolucao deveria ser bloqueada com o processo aberto em mais de uma unidade.'
        );
        $this->assertStringContainsString(self::$destinatario['SIGLA_UNIDADE'], $strResultado);
        $this->assertStringContainsString($this->unidadeInterna(), $strResultado);
        $this->assertEquals(
            $numDocumentosOrigem,
            $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_A, self::$processoTeste['PROTOCOLO']),
            'A devolucao bloqueada nao deveria alterar o processo na origem.'
        );
    }

    /**
     * Remove os mapeamentos: a flag de multiplos orgaos afetaria as classes seguintes.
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
