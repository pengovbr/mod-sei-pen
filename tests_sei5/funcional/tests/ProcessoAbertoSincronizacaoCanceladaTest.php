<?php

use PHPUnit\Framework\Attributes\{Depends, Group};

/**
 * CT-15 (#1015): cancelamento encerra a sincronizacao e permite nova tentativa.
 *
 * ORG1 envia o processo aberto para ORG2; ORG2 solicita a sincronizacao, o tramite
 * e cancelado e, apos processar pendencias, ORG2 registra o cancelamento, exibe o
 * indicador de falha, desbloqueia o processo e uma segunda sincronizacao conclui.
 *
 * O cancelamento do tramite de sincronizacao e feito pela API do Tramita dentro do teste,
 * porque no fluxo de sincronizacao nao ha cancelamento pela tela.
 *
 * Execution Groups
 * #[Group('execute_alone_group9')]
 */
class ProcessoAbertoSincronizacaoCanceladaTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;
    public static $processoTeste;

    /**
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

    private function contarAndamentosNoBanco(string $strContexto, array $arrIdTarefaModulo): int
    {
        $strMarcadores = implode(', ', array_fill(0, count($arrIdTarefaModulo), '?'));
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            "select count(*) as total from atividade a
               inner join tarefa t on t.id_tarefa = a.id_tarefa
               inner join protocolo p on p.id_protocolo = a.id_protocolo
              where p.protocolo_formatado = ? and t.id_tarefa_modulo in ($strMarcadores)",
            array_merge(array(self::$processoTeste['PROTOCOLO']), $arrIdTarefaModulo)
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    private function processoBloqueadoNoBanco(string $strContexto): bool
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrEstado = $objBanco->query(
            'select sta_estado from protocolo where protocolo_formatado = ?',
            array(self::$processoTeste['PROTOCOLO'])
        );

        return trim((string) $arrEstado[0]['STA_ESTADO']) === ProtocoloRN::$TE_PROCEDIMENTO_BLOQUEADO;
    }

    private function processarPendenciasAte(callable $fnCondicao): void
    {
        for ($i = 0; $i < 45 && !$fnCondicao(); $i++) {
            $this->executarTramitarPendenciasSimples();
            sleep(3);
        }
    }

    private function lerAndamentos(array $arrOrgao): string
    {
        $this->entrarComo($arrOrgao);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->paginaProcesso->navegarParaConsultarAndamentos();
        $strTexto = $this->paginaBase->elByCss('body')->getText();
        $this->paginaBase->frame(null);

        // A descricao do andamento pode quebrar linha na tabela.
        return preg_replace('/\s+/u', ' ', $strTexto);
    }

    private function solicitarSincronizacaoNoDestino(): string
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->assertTrue(
            $this->paginaProcesso->validarBotaoExiste('Sincronizar Processo'),
            'Pre-condicao: o destino deveria exibir o botao Sincronizar Processo.'
        );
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

        return $strAlerta;
    }

    /**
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

    #[Depends('test_configurar_mapeamentos_envio_parcial')]
    public function test_destino_recebe_processo_aberto()
    {
        putenv('DATABASE_HOST=org1-database');

        self::$processoTeste = $this->gerarDadosProcessoTeste(self::$remetente);
        $objProtocoloDTO = $this->cadastrarProcessoFixture(self::$processoTeste);
        $arrDoc = $this->gerarDadosDocumentoInternoTeste(self::$remetente);
        $this->cadastrarDocumentoInternoFixture($arrDoc, $objProtocoloDTO->getDblIdProtocolo());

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

        $this->processarPendenciasAte(function () {
            return $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B) >= 1;
        });

        $this->assertEquals(1, $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B), 'Pre-condicao: o processo nao chegou ao destino.');
    }

    /**
     * A partir daqui nao processar pendencias antes do cancelamento: a origem
     * concluiria a sincronizacao e nao haveria tramite a cancelar.
     */
    #[Depends('test_destino_recebe_processo_aberto')]
    public function test_destino_solicita_sincronizacao()
    {
        $strAlerta = $this->solicitarSincronizacaoNoDestino();

        $this->assertStringContainsString(
            'realizada com sucesso',
            $strAlerta,
            'Pre-condicao: a solicitacao de sincronizacao deveria ser aceita. Alerta recebido: ' . $strAlerta
        );
        $this->assertTrue(
            $this->processoBloqueadoNoBanco(CONTEXTO_ORGAO_B),
            'Pre-condicao: o processo deveria ficar bloqueado apos a solicitacao.'
        );
    }

    /**
     * Cancela o tramite de sincronizacao pendente no Tramita (SOLICITACAO_PENDENCIA),
     * sem a tela, pois o fluxo de sincronizacao nao oferece cancelamento ao usuario.
     */
    #[Depends('test_destino_solicita_sincronizacao')]
    public function test_cancelar_tramite_de_sincronizacao()
    {
        $objBanco = new DatabaseUtils(CONTEXTO_ORGAO_B);
        $arrNumeroRegistro = $objBanco->query(
            'select pe.numero_registro from md_pen_processo_eletronico pe
               inner join protocolo p on p.id_protocolo = pe.id_procedimento
              where p.protocolo_formatado = ?',
            array(self::$processoTeste['PROTOCOLO'])
        );
        $this->assertNotEmpty($arrNumeroRegistro, 'Pre-condicao: NRE do processo nao encontrado no destino.');
        $strNumeroRegistro = $arrNumeroRegistro[0]['NUMERO_REGISTRO'] ?? $arrNumeroRegistro[0]['numero_registro'];

        $objClienteApi = $this->instanciarClienteApiOrgaoA();
        $objResposta = $objClienteApi->request('GET', 'tramites', [
            'query' => [
                'NRE' => $strNumeroRegistro,
                'situacaoAtual' => ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_SOLICITACAO_PENDENCIA,
            ],
        ]);
        $objJson = json_decode((string) $objResposta->getBody());
        $this->assertNotEmpty(
            $objJson->tramites ?? [],
            'Pre-condicao: o tramite de sincronizacao deveria estar pendente no Tramita.'
        );

        $idt = $objJson->tramites[0]->IDT;
        $objClienteApi->request('DELETE', "tramites/{$idt}", ['query' => ['IDT' => $idt]]);
    }

    /**
     * Cliente da API do Tramita com o certificado do orgao A, remetente do tramite de sincronizacao
     * (unico que o Tramita aceita cancelar). Evita depender do certificado da configuracao do modulo,
     * que o container de teste nao define.
     */
    private function instanciarClienteApiOrgaoA()
    {
        return new \GuzzleHttp\Client([
            'base_uri' => PEN_ENDERECO_WEBSERVICE,
            'timeout' => ProcessoEletronicoRN::WS_TIMEOUT_CONEXAO,
            'headers' => [
                'Accept' => '*/*',
                'Content-Type' => 'application/json',
            ],
            'cert' => [
                self::$remetente['LOCALIZACAO_CERTIFICADO_DIGITAL'],
                self::$remetente['SENHA_CERTIFICADO_DIGITAL'],
            ],
        ]);
    }

    /**
     * Cancelamento registrado no destino com o texto do CT-14, indicador de falha e desbloqueio.
     */
    #[Depends('test_cancelar_tramite_de_sincronizacao')]
    public function test_cancelamento_encerra_sincronizacao()
    {
        $arrTarefaCancelado = array('PEN_SINC_MULTIPLOS_ORGAOS_CANCELADO', 'PEN_SINC_MULTIPLOS_ORGAOS_CANCELADO_AUTO');

        $this->processarPendenciasAte(function () use ($arrTarefaCancelado) {
            return $this->contarAndamentosNoBanco(CONTEXTO_ORGAO_B, $arrTarefaCancelado) >= 1;
        });

        $this->assertEquals(
            1,
            $this->contarAndamentosNoBanco(CONTEXTO_ORGAO_B, $arrTarefaCancelado),
            'O destino deveria registrar o cancelamento da sincronizacao.'
        );

        $strProtocolo = self::$processoTeste['PROTOCOLO'];
        $strAndamento = "A sincroniza\u{00E7}\u{00E3}o do processo $strProtocolo foi cancelada pelo sistema de origem. "
            . 'Por favor, entre em contato com a equipe gestora desse sistema para entender o que motivou o encerramento da sincronia.';
        $this->assertStringContainsString(
            $strAndamento,
            $this->lerAndamentos(self::$destinatario),
            'Andamento de cancelamento ausente no destino.'
        );

        $this->assertFalse(
            $this->processoBloqueadoNoBanco(CONTEXTO_ORGAO_B),
            'O processo deveria ser desbloqueado no destino apos o cancelamento.'
        );

        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore($strProtocolo);
        $this->assertFalse($this->paginaProcesso->processoBloqueado(), 'A arvore nao deveria exibir o processo bloqueado.');

        $this->paginaBase->frame(null);
        $this->paginaBase->frame('ifrArvore');
        $arrIconeFalha = $this->paginaBase->elementsByXPath("//*[starts-with(@title, 'A sincroniza')]");
        $this->paginaBase->frame(null);

        $this->assertNotEmpty(
            $arrIconeFalha,
            'A arvore deveria exibir o indicador "A sincronizacao nao foi concluida em ...".'
        );
    }

    /**
     * Nova sincronizacao apos o cancelamento traz o documento incluido na origem.
     */
    #[Depends('test_cancelamento_encerra_sincronizacao')]
    public function test_nova_sincronizacao_conclui()
    {
        putenv('DATABASE_HOST=org1-database');

        $objProtocoloDTO = $this->consultarProcessoFixture(self::$processoTeste['PROTOCOLO'], ProtocoloRN::$TP_PROCEDIMENTO);
        $arrDoc = $this->gerarDadosDocumentoInternoTeste(self::$remetente);
        $this->cadastrarDocumentoInternoFixture($arrDoc, $objProtocoloDTO->getDblIdProtocolo());

        $numDocumentosEsperados = $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_A);
        $numSucessosAntes = $this->contarAndamentosNoBanco(CONTEXTO_ORGAO_A, array('PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_SUCESSO'));

        $strAlerta = $this->solicitarSincronizacaoNoDestino();
        $this->assertStringContainsString(
            'realizada com sucesso',
            $strAlerta,
            'A nova solicitacao de sincronizacao deveria ser aceita apos o cancelamento. Alerta recebido: ' . $strAlerta
        );

        $this->processarPendenciasAte(function () use ($numDocumentosEsperados) {
            return $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B) >= $numDocumentosEsperados
                && !$this->processoBloqueadoNoBanco(CONTEXTO_ORGAO_B);
        });

        $this->assertEquals(
            $numDocumentosEsperados,
            $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B),
            'A segunda sincronizacao deveria trazer o documento incluido na origem.'
        );
        $this->assertGreaterThan(
            $numSucessosAntes,
            $this->contarAndamentosNoBanco(CONTEXTO_ORGAO_A, array('PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_SUCESSO')),
            'A origem deveria registrar a sincronizacao realizada com sucesso.'
        );
        $this->assertFalse(
            $this->processoBloqueadoNoBanco(CONTEXTO_ORGAO_B),
            'O processo deveria estar desbloqueado no destino ao fim da sincronizacao.'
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
