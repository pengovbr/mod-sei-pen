<?php

use PHPUnit\Framework\Attributes\{Depends, Group};

/**
 * CT-16 (#1016 / #1333): a recusa encerra a sincronizacao sem incluir nada.
 *
 * Pre: o orgao A inclui um documento de tipo nao mapeado no orgao B.
 * Passos: o orgao B solicita a sincronizacao; as pendencias sao processadas.
 * Esperado: recusa; nenhum documento novo no orgao B; andamento de sincronizacao
 * interrompida com o motivo da recusa; processo desbloqueado.
 */
#[Group('execute_alone_group18')]
class ProcessoAbertoSincronizacaoRecusadaTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;
    public static $processoTeste;

  function setUp(): void
    {
      parent::setUp();
      $parametrosOrgaoA = new ParameterUtils(CONTEXTO_ORGAO_B);
      $parametrosOrgaoA->setParameter('PEN_TIPO_DOCUMENTO_PADRAO_RECEBIMENTO', null);
  }

  function tearDown(): void
    {
      parent::tearDown();
      $parametrosOrgaoA = new ParameterUtils(CONTEXTO_ORGAO_B);
      $parametrosOrgaoA->setParameter('PEN_TIPO_DOCUMENTO_PADRAO_RECEBIMENTO', 999);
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

        // Conferencia da pre-condicao. O UPDATE acima nao reclama quando nao
        // encontra linha, e a gravacao pela tela pode falhar em silencio - sem
        // esta checagem o teste seguia como se o mapeamento existisse, e os
        // verdes desta classe nao provavam que o fluxo multiplos orgaos foi
        // realmente exercitado.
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

    private function processarPendenciasAte(callable $fnCondicao, int $numCiclosMax = 45): void
    {
        for ($i = 0; $i < $numCiclosMax; $i++) {
            $this->executarTramitarPendenciasSimples();

            // Espera pelo EFEITO, nao pelo relogio. A versao anterior fazia
            // 8 ciclos fixos com sleep(3): quando o barramento demorava mais que
            // isso o teste falhava, e quando respondia rapido desperdicava tempo.
            //
            // O teto precisa ser ALTO por causa da fila. O monitoramento
            // processa um lote limitado por execucao (ver NUMERO_PROCESSOS_MONITORAMENTO
            // e MAXIMO_PROCESSOS_MONITORAMENTO em PendenciasTramiteRN), e ao rodar
            // dentro da suite a fila ja chega com quase 200 pendencias deixadas
            // pelas classes anteriores. O tramite deste teste entra atras de todas
            // elas. Isolado a fila e curta e bastam poucos ciclos - foi por isso
            // que a classe passava sozinha e falhava na suite.
            //
            // Ciclos extras custam pouco: a condicao consulta o banco e o laco
            // encerra assim que o efeito chega.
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

    private function contarDocumentos(array $arrOrgao): int
    {
        $this->entrarComo($arrOrgao);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $arrDocumentos = $this->paginaProcesso->listarDocumentos();

        return is_array($arrDocumentos) ? count($arrDocumentos) : 0;
    }

    /**
     * Conta, no banco do orgao informado, os andamentos de sincronizacao
     * interrompida por recusa do processo. Condicao de espera das pendencias:
     * a recusa nao muda a contagem de documentos.
     */
    private function contarAndamentosRecusaSincronizacaoNoBanco(string $strContexto): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select count(*) as total from atividade
              where id_tarefa = (select id_tarefa from tarefa where id_tarefa_modulo = ?)
                and id_protocolo = (select id_protocolo from protocolo
                                     where protocolo_formatado = ?)',
            array(
                ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_SINC_MULTIPLOS_ORGAOS_RECUSA,
                self::$processoTeste['PROTOCOLO']
            )
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    /**
     * Cenario: processo aberto e sincronizado entre A e B, com um documento.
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
            'Pre-condicao: o orgao B deveria ter recebido o documento enviado pelo orgao A.'
        );
    }

    /**
     * Pre: o orgao A inclui documento de tipo nao mapeado no orgao B.
     */
    #[Depends('test_enviar_processo_aberto_para_o_destino')]
    public function test_orgao_a_inclui_documento_de_tipo_nao_mapeado_no_destino()
    {
        $objBancoDestino = new DatabaseUtils(CONTEXTO_ORGAO_B);
        $arrMapeamento = $objBancoDestino->query(
            'select r.id_serie from md_pen_rel_doc_map_recebido r
               join serie s on s.id_serie = r.id_serie
              where s.nome = ?',
            array(self::$destinatario['TIPO_DOCUMENTO_NAO_MAPEADO'])
        );
        $this->assertEmpty(
            $arrMapeamento,
            'Pre-condicao: o tipo ' . self::$destinatario['TIPO_DOCUMENTO_NAO_MAPEADO']
                . ' nao pode estar mapeado para recebimento no orgao B.'
        );

        putenv('DATABASE_HOST=org1-database');
        $objProtocoloDTO = $this->consultarProcessoFixture(
            self::$processoTeste['PROTOCOLO'],
            ProtocoloRN::$TP_PROCEDIMENTO
        );
        $arrDocNaoMapeado = $this->gerarDadosDocumentoInternoTeste(self::$remetente);
        $arrDocNaoMapeado['TIPO_DOCUMENTO'] = self::$destinatario['TIPO_DOCUMENTO_NAO_MAPEADO'];
        $this->cadastrarDocumentoInternoFixture($arrDocNaoMapeado, $objProtocoloDTO->getDblIdProtocolo());

        $this->assertEquals(
            2,
            $this->contarDocumentos(self::$remetente),
            'Pre-condicao: o orgao A deveria ter dois documentos antes da sincronizacao.'
        );
    }

    /**
     * Passos: o orgao B solicita a sincronizacao; as pendencias sao processadas.
     */
    #[Depends('test_orgao_a_inclui_documento_de_tipo_nao_mapeado_no_destino')]
    public function test_orgao_b_solicita_sincronizacao_e_processa_pendencias()
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->assertTrue(
            $this->paginaProcesso->validarBotaoExiste('Sincronizar Processo'),
            'Pre-condicao: o botao Sincronizar Processo deveria estar disponivel no orgao B.'
        );
        $this->solicitarSincronizacaoEConfirmar();

        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->assertTrue(
            $this->paginaProcesso->processoBloqueado(),
            'Pre-condicao: o processo deveria ficar bloqueado no orgao B enquanto a sincronizacao esta pendente.'
        );

        putenv('DATABASE_HOST=org1-database');
        $this->processarPendenciasAte(function () {
            return $this->contarAndamentosRecusaSincronizacaoNoBanco(CONTEXTO_ORGAO_B) > 0;
        });
    }

    /**
     * Esperado: recusa, registrada no andamento "A sincronizacao foi interrompida,
     * apos o sistema de destino rejeitar a tramitacao. [motivo]. ..." do orgao B.
     */
    #[Depends('test_orgao_b_solicita_sincronizacao_e_processa_pendencias')]
    public function test_recusa_registra_andamento_de_sincronizacao_interrompida()
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->paginaProcesso->navegarParaConsultarAndamentos();

        $nomeTipoDocumentoNaoMapeado = mb_convert_encoding(self::$destinatario['TIPO_DOCUMENTO_NAO_MAPEADO'], "ISO-8859-1");
        $strAndamento = "A sincroniza\xe7\xe3o foi interrompida, ap\xf3s o sistema de destino rejeitar a tramita\xe7\xe3o. "
            . "O Documento do tipo {$nomeTipoDocumentoNaoMapeado} n\xe3o est\xe1 mapeado para recebimento no sistema de destino. "
            . "OBS: A recusa \xe9 uma das tr\xeas formas de conclus\xe3o de tr\xe2mite. Portanto, n\xe3o \xe9 um erro";

        $this->assertTrue(
            $this->paginaProcesso->validarHistorioSincronizacao($strAndamento),
            'A recusa da sincronizacao, com o motivo do tipo de documento nao mapeado, '
                . 'nao foi registrada nos andamentos do processo no orgao B.'
        );
    }

    /**
     * Esperado: nenhum documento novo no orgao B.
     */
    #[Depends('test_recusa_registra_andamento_de_sincronizacao_interrompida')]
    public function test_nenhum_documento_novo_no_destino()
    {
        $this->assertEquals(
            1,
            $this->contarDocumentos(self::$destinatario),
            'A sincronizacao recusada nao pode incluir documento novo no orgao B.'
        );
    }

    /**
     * Esperado: processo desbloqueado.
     */
    #[Depends('test_nenhum_documento_novo_no_destino')]
    public function test_processo_desbloqueado_no_destino()
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);

        $this->assertFalse(
            $this->paginaProcesso->processoBloqueado(),
            'Apos a recusa da sincronizacao o processo deveria estar desbloqueado no orgao B.'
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
