<?php

use PHPUnit\Framework\Attributes\{Depends, Group};

/**
 * CU-17 de docs/casos-uso-processo-aberto.md.
 *
 * Documento interno GERADO e NAO ASSINADO impede a tramitacao do processo aberto.
 *
 * O modulo tem a guarda em varios pontos:
 *   pen_procedimento_expedir.php          - bloqueia o envio pela tela
 *   SincronizacaoExpedirProcedimentoRN    - recusa sincronizacao e envio
 *
 * Este teste cobre o caminho de tela, que e deterministico. A assercao e sobre o
 * EFEITO: o documento nao assinado nao pode chegar ao outro orgao.
 *
 * CT-14 (#1091): documento interno nao assinado na ORIGEM durante o pedido de
 * sincronizacao do destino. A guarda roda no processamento de pendencias: a origem
 * cancela o tramite e o destino registra o cancelamento e desbloqueia o processo.
 *
 * Execution Groups
 * #[Group('execute_alone_group11')]
 */
class ProcessoAbertoDocumentoNaoAssinadoTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;
    public static $processoTeste;
    public static $processoCt14;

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
    }

    private function contarDocumentos(array $arrOrgao): int
    {
        $this->entrarComo($arrOrgao);
        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);
        $arrDocumentos = $this->paginaProcesso->listarDocumentos();

        return is_array($arrDocumentos) ? count($arrDocumentos) : 0;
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

    private function contarAndamentosNoBanco(string $strContexto, string $strProtocolo, array $arrIdTarefaModulo): int
    {
        $strMarcadores = implode(', ', array_fill(0, count($arrIdTarefaModulo), '?'));
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            "select count(*) as total from atividade a
               inner join tarefa t on t.id_tarefa = a.id_tarefa
               inner join protocolo p on p.id_protocolo = a.id_protocolo
              where p.protocolo_formatado = ? and t.id_tarefa_modulo in ($strMarcadores)",
            array_merge(array($strProtocolo), $arrIdTarefaModulo)
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    private function lerAndamentos(array $arrOrgao, string $strProtocolo): string
    {
        $this->entrarComo($arrOrgao);
        $this->abrirProcessoEAguardarArvore($strProtocolo);
        $this->paginaProcesso->navegarParaConsultarAndamentos();
        $strTexto = $this->paginaBase->elByCss('body')->getText();
        $this->paginaBase->frame(null);

        // A descricao do andamento pode quebrar linha na tabela.
        return preg_replace('/\s+/u', ' ', $strTexto);
    }

    /**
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

        $arrDoc = $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_pequeno_A.pdf');
        $this->cadastrarDocumentoExternoFixture($arrDoc, $objProtocoloDTO->getDblIdProtocolo());

        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);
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

        $this->assertEquals(
            1,
            $this->contarDocumentos(self::$destinatario),
            'Pre-condicao: o destino deveria ter recebido o documento externo.'
        );
    }

    /**
     * CU-17: documento interno nao assinado impede a devolucao.
     */
    #[Depends('test_enviar_processo_aberto_para_o_destino')]
    public function test_cu17_documento_interno_nao_assinado_impede_tramitacao()
    {
        putenv('DATABASE_HOST=org2-database');

        $objProtocoloDTO = $this->consultarProcessoFixture(
            self::$processoTeste['PROTOCOLO'],
            ProtocoloRN::$TP_PROCEDIMENTO
        );

        // Documento GERADO e deliberadamente NAO assinado.
        $arrDocInterno = $this->gerarDadosDocumentoInternoTeste(self::$destinatario);
        $this->cadastrarDocumentoInternoFixture(
            $arrDocInterno,
            $objProtocoloDTO->getDblIdProtocolo(),
            false
        );

        $this->assertEquals(
            2,
            $this->contarDocumentos(self::$destinatario),
            'Pre-condicao: o destino deveria ter dois documentos, um deles nao assinado.'
        );

        // Tentativa de devolucao. A guarda deve impedir - por excecao na tela ou
        // por recusa no processamento. Qualquer das duas e aceitavel aqui.
        $this->entrarComo(self::$destinatario);
        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);

        try {
            $this->tramitarProcessoExternamenteMultiplosOrgaoDestinatario(true);
        } catch (\Exception $e) {
            // esperado: a guarda interrompeu a tramitacao
        }

        putenv('DATABASE_HOST=org1-database');
        for ($i = 0; $i < 6; $i++) {
            $this->executarTramitarPendenciasSimples();
            sleep(3);
        }

        $this->assertEquals(
            1,
            $this->contarDocumentos(self::$remetente),
            'CU-17: a origem nao pode receber o documento interno nao assinado. Se contar 2, a '
            . 'guarda de documento gerado e nao assinado deixou de funcionar.'
        );
    }

    /**
     * CT-14: processo novo, para nao herdar o documento nao assinado do destino do CU-17.
     */
    #[Depends('test_enviar_processo_aberto_para_o_destino')]
    public function test_ct14_destino_recebe_processo_aberto()
    {
        // Garante que os dados criados pelas fixtures no início do teste sejam gravados no banco do órgão A
        putenv('DATABASE_HOST=org1-database');

        // As fixtures não passam pela tela. Elas usam o código do SEI direto no container de testes e gravam no banco.
        // As fixtures criam dados com o código do SEI, sem abrir o navegador. 
        // É como se alguém tivesse cadastrado pela tela, só que mais rápido.
        self::$processoCt14 = $this->gerarDadosProcessoTeste(self::$remetente);
        $objProtocoloDTO = $this->cadastrarProcessoFixture(self::$processoCt14);
        $arrDoc = $this->gerarDadosDocumentoInternoTeste(self::$remetente);
        $this->cadastrarDocumentoInternoFixture($arrDoc, $objProtocoloDTO->getDblIdProtocolo());

        // Selenium: Controla o Chrome: faz login, clica, lê textos.
        $this->entrarComo(self::$remetente);
        $this->abrirProcessoEAguardarArvore(self::$processoCt14['PROTOCOLO']);
        $this->tramitarProcessoExternamente(
            self::$processoCt14['PROTOCOLO'],
            self::$destinatario['REP_ESTRUTURAS'],
            self::$destinatario['NOME_UNIDADE'],
            self::$destinatario['SIGLA_UNIDADE_HIERARQUIA'],
            false,
            null,
            PEN_WAIT_TIMEOUT,
            true,
            true
        );


        // Aguarda até que o documento chegue ao destino ou até atingir o limite de tentativas.
        // DatabaseUtils: Faz consultas SQL direto no banco de cada órgão.

        for ($i = 0; $i < 45 && $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B, self::$processoCt14['PROTOCOLO']) < 1; $i++) {
            $this->executarTramitarPendenciasSimples();
            sleep(3);
        }

        $this->assertEquals(
            1,
            $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B, self::$processoCt14['PROTOCOLO']),
            'Pre-condicao: o processo nao chegou ao destino.'
        );
    }

    /**
     * CT-14: origem inclui documento interno gerado e NAO assinado.
     */
    #[Depends('test_ct14_destino_recebe_processo_aberto')]
    public function test_ct14_origem_inclui_documento_interno_nao_assinado()
    {
        putenv('DATABASE_HOST=org1-database');

        $objProtocoloDTO = $this->consultarProcessoFixture(
            self::$processoCt14['PROTOCOLO'],
            ProtocoloRN::$TP_PROCEDIMENTO
        );
        $arrDocInterno = $this->gerarDadosDocumentoInternoTeste(self::$remetente);
        $this->cadastrarDocumentoInternoFixture($arrDocInterno, $objProtocoloDTO->getDblIdProtocolo(), false);

        $this->assertEquals(
            2,
            $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_A, self::$processoCt14['PROTOCOLO']),
            'Pre-condicao: a origem deveria ter dois documentos, um deles nao assinado.'
        );
    }

    /**
     * CT-14: destino solicita a sincronizacao e o processo fica bloqueado.
     */
    #[Depends('test_ct14_origem_inclui_documento_interno_nao_assinado')]
    public function test_ct14_destino_solicita_sincronizacao()
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoCt14['PROTOCOLO']);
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
            'Pre-condicao: a solicitacao de sincronizacao deveria ser aceita. Alerta recebido: ' . $strAlerta
        );

        $this->abrirProcessoEAguardarArvore(self::$processoCt14['PROTOCOLO']);
        $this->assertTrue(
            $this->paginaProcesso->processoBloqueado(),
            'Pre-condicao: o processo deveria ficar bloqueado apos a solicitacao.'
        );
    }

    /**
     * CT-14: ao processar pendencias a origem cancela o tramite, os dois orgaos
     * registram o andamento e o destino desbloqueia o processo.
     */
    #[Depends('test_ct14_destino_solicita_sincronizacao')]
    public function test_ct14_sincronizacao_cancelada_por_documento_nao_assinado()
    {
        $strProtocolo = self::$processoCt14['PROTOCOLO'];
        $arrTarefaCanceladoDestino = array('PEN_SINC_MULTIPLOS_ORGAOS_CANCELADO', 'PEN_SINC_MULTIPLOS_ORGAOS_CANCELADO_AUTO');

        // Origem cancela num ciclo e o destino so percebe o cancelamento num ciclo seguinte.
        for ($i = 0; $i < 45 && $this->contarAndamentosNoBanco(CONTEXTO_ORGAO_B, $strProtocolo, $arrTarefaCanceladoDestino) < 1; $i++) {
            $this->executarTramitarPendenciasSimples();
            sleep(3);
        }

        $this->assertEquals(
            1,
            $this->contarAndamentosNoBanco(CONTEXTO_ORGAO_A, $strProtocolo, array('PEN_SINC_MULTIPLOS_ORGAOS_CANCELADO_NAO_ASSINADO')),
            'A origem deveria cancelar o tramite por documento interno nao assinado.'
        );
        $this->assertEquals(
            1,
            $this->contarAndamentosNoBanco(CONTEXTO_ORGAO_B, $strProtocolo, $arrTarefaCanceladoDestino),
            'O destino deveria registrar o cancelamento automatico da sincronizacao.'
        );

        $strAndamentoOrigem = "Tramita\u{00E7}\u{00E3}o externa do processo $strProtocolo cancelada. "
            . "N\u{00E3}o \u{00E9} poss\u{00ED}vel sincronizar processos com documentos internos gerados e n\u{00E3}o assinados.";
        $this->assertStringContainsString(
            $strAndamentoOrigem,
            $this->lerAndamentos(self::$remetente, $strProtocolo),
            'Andamento de cancelamento ausente na origem.'
        );

        $strAndamentoDestino = "A sincroniza\u{00E7}\u{00E3}o do processo $strProtocolo foi cancelada pelo sistema de origem. "
            . 'Por favor, entre em contato com a equipe gestora desse sistema para entender o que motivou o encerramento da sincronia.';
        $this->assertStringContainsString(
            $strAndamentoDestino,
            $this->lerAndamentos(self::$destinatario, $strProtocolo),
            'Andamento de cancelamento ausente no destino.'
        );

        $objBanco = new DatabaseUtils(CONTEXTO_ORGAO_B);
        $arrEstado = $objBanco->query(
            'select sta_estado from protocolo where protocolo_formatado = ?',
            array($strProtocolo)
        );
        $this->assertNotEquals(
            ProtocoloRN::$TE_PROCEDIMENTO_BLOQUEADO,
            trim((string) $arrEstado[0]['STA_ESTADO']),
            'O processo deveria ser desbloqueado no destino.'
        );

        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore($strProtocolo);
        $this->assertFalse(
            $this->paginaProcesso->processoBloqueado(),
            'A arvore do destino nao deveria exibir o processo como bloqueado.'
        );
    }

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
