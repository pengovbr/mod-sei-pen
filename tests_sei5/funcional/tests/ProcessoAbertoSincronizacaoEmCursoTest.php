<?php

use PHPUnit\Framework\Attributes\{Depends, Group};

/**
 * CT-09 (#1056): interacoes bloqueadas com sincronizacao em curso.
 *
 * ORG1 envia o processo aberto e sincronizado para ORG2. Em ORG2 a unidade que
 * recebeu solicita a sincronizacao e, sem processar pendencias, o teste valida:
 * mensagem de sucesso, processo bloqueado, icone de sincronizacao pendente,
 * andamento de pedido manual, botoes de envio/sincronizacao ocultos e nenhum
 * segundo tramite.
 *
 * Execution Groups
 * #[Group('execute_alone_group9')]
 */
class ProcessoAbertoSincronizacaoEmCursoTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;
    public static $processoTeste;
    public static $numTramitesAposSolicitacao;

    /**
     * Cria o Mapeamento de Envio Parcial para a contraparte.
     * Apenas a origem (ORG1) mantem o processo aberto; com os dois lados marcados
     * nenhum orgao fica como dono do processo.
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

    private function contarDocumentosNoBanco(string $strContexto): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select count(*) as total from documento
              where id_procedimento = (select id_protocolo from protocolo where protocolo_formatado = ?)',
            array(self::$processoTeste['PROTOCOLO'])
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    private function contarTramitesNoBanco(string $strContexto): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select count(*) as total from md_pen_tramite tra
               inner join md_pen_processo_eletronico pen on pen.numero_registro = tra.numero_registro
               inner join protocolo p on p.id_protocolo = pen.id_procedimento
              where p.protocolo_formatado = ?',
            array(self::$processoTeste['PROTOCOLO'])
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    private function contarPedidosSincronizacaoManualNoBanco(string $strContexto): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select count(*) as total from atividade a
               inner join tarefa t on t.id_tarefa = a.id_tarefa
               inner join protocolo p on p.id_protocolo = a.id_protocolo
              where p.protocolo_formatado = ? and t.id_tarefa_modulo = ?',
            array(self::$processoTeste['PROTOCOLO'], 'PEN_PEDIDO_SINC_MANUAL_MULTIPLOS_ORGAOS')
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    /**
     * Mapeamentos de envio parcial nos dois orgaos.
     *
     * #[Depends('CenarioBaseTestCase::setUpBeforeClass')]
     */
    public function test_configurar_mapeamentos_envio_parcial()
    {
        self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_A);
        self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_B);

        $this->entrarComo(self::$destinatario);
        $this->configurarMapeamento(self::$remetente, CONTEXTO_ORGAO_B, false);

        $this->entrarComo(self::$remetente);
        $this->configurarMapeamento(self::$destinatario, CONTEXTO_ORGAO_A, true);
    }

    /**
     * Pre-condicao: processo aberto no orgao B, com o botao de sincronizar disponivel.
     */
    #[Depends('test_configurar_mapeamentos_envio_parcial')]
    public function test_destino_recebe_processo_aberto()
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
        for ($i = 0; $i < 45 && $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B) < 1; $i++) {
            $this->executarTramitarPendenciasSimples();
            sleep(3);
        }
        $this->assertEquals(1, $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B), 'Pre-condicao: o processo nao chegou ao destino.');

        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->assertTrue(
            $this->paginaProcesso->validarBotaoExiste('Sincronizar Processo'),
            'Pre-condicao: a unidade que recebeu deveria exibir o botao Sincronizar Processo.'
        );
    }

    /**
     * A solicitacao de sincronizacao e aceita e a tela e atualizada com a mensagem de sucesso.
     */
    #[Depends('test_destino_recebe_processo_aberto')]
    public function test_solicitar_sincronizacao_exibe_mensagem_de_sucesso()
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->paginaProcesso->solicitarSincronizacao('Sincronizar Processo');

        // O alerta so aparece depois que a pagina de sincronizacao recarrega a arvore.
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

        // Sem processar pendencias a partir daqui: a sincronizacao precisa continuar em curso.
        self::$numTramitesAposSolicitacao = $this->contarTramitesNoBanco(CONTEXTO_ORGAO_B);
    }

    /**
     * Com a sincronizacao em curso o processo fica bloqueado e exibe o icone de pedido pendente.
     */
    #[Depends('test_solicitar_sincronizacao_exibe_mensagem_de_sucesso')]
    public function test_processo_fica_bloqueado_com_icone_de_sincronizacao_pendente()
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);

        $this->assertTrue(
            $this->paginaProcesso->processoBloqueado(),
            'O processo deveria estar bloqueado durante a sincronizacao.'
        );

        $this->paginaBase->frame(null);
        $this->paginaBase->frame('ifrArvore');
        $arrIcones = $this->paginaBase->elementsByXPath("//*[starts-with(@title, 'Pedido de sincroniza')]");
        $this->paginaBase->frame(null);

        $this->assertNotEmpty(
            $arrIcones,
            'A arvore deveria exibir o icone "Pedido de sincronizacao realizado em ...".'
        );
    }

    /**
     * Consultar Andamento registra o pedido de sincronizacao manual.
     */
    #[Depends('test_processo_fica_bloqueado_com_icone_de_sincronizacao_pendente')]
    public function test_andamento_registra_pedido_de_sincronizacao_manual()
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->paginaProcesso->navegarParaConsultarAndamentos();

        $strAndamentos = $this->paginaBase->elByCss('body')->getText();
        $this->paginaBase->frame(null);

        $this->assertStringContainsString(
            mb_convert_encoding('Pedido de sincronização manual múltiplos órgãos', 'UTF-8', 'ISO-8859-1'),
            $strAndamentos,
            'O andamento do pedido de sincronizacao manual deveria constar no processo.'
        );
    }

    /**
     * Botoes de envio e sincronizacao indisponiveis e nenhum segundo tramite.
     */
    #[Depends('test_andamento_registra_pedido_de_sincronizacao_manual')]
    public function test_botoes_de_envio_e_sincronizacao_indisponiveis()
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);

        $this->assertFalse(
            $this->paginaProcesso->validarBotaoExiste('Sincronizar Processo'),
            'Nova sincronizacao nao deveria estar disponivel com a sincronizacao em curso.'
        );
        $this->assertFalse(
            $this->paginaProcesso->validarBotaoExiste('Envio Externo de Processo'),
            'Envio Externo nao deveria estar disponivel com a sincronizacao em curso.'
        );
        $this->paginaBase->frame(null);

        $this->assertEquals(
            1,
            $this->contarPedidosSincronizacaoManualNoBanco(CONTEXTO_ORGAO_B),
            'Deveria existir um unico pedido de sincronizacao manual.'
        );
        $this->assertEquals(
            self::$numTramitesAposSolicitacao,
            $this->contarTramitesNoBanco(CONTEXTO_ORGAO_B),
            'Nenhum segundo tramite deveria ser criado com a sincronizacao em curso.'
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
