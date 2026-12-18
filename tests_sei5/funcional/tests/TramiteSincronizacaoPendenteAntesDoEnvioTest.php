<?php

use PHPUnit\Framework\Attributes\{Depends, Group};

/**
 * CT-10 (#1235 / PR #1243): novo envio com tramite anterior em andamento.
 *
 * Com o tramite anterior parado no Tramita GOV.BR (pendencias ainda nao
 * processadas), nova sincronizacao, devolucao e Envio Externo para o mesmo
 * destino nao podem seguir: o sistema orienta o usuario, sem os erros crus
 * 0044 e 0047, e sem gerar segundo NRE para o mesmo processo e destino.
 *
 * Situacoes cobertas:
 *   2 - envio do processo aberto concluido pela origem, sem o destino processar
 *   0 - sincronizacao solicitada pelo destino, sem a origem processar
 */
#[Group('execute_alone_group17')]
class TramiteSincronizacaoPendenteAntesDoEnvioTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;
    public static $processoTeste;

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

    private function contarNumerosRegistroNoBanco(string $strContexto): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select count(distinct pen.numero_registro) as total from protocolo p
              inner join md_pen_processo_eletronico pen on p.id_protocolo = pen.id_procedimento
              where p.protocolo_formatado = ?',
            array(self::$processoTeste['PROTOCOLO'])
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    private function assertMensagemTramiteEmAndamento(string $strMensagem, string $strAcao): void
    {
        $this->assertStringContainsString(
            self::$processoTeste['PROTOCOLO'],
            $strMensagem,
            $strAcao . ' deveria informar o processo com tramite em andamento.'
        );
        $this->assertStringContainsString(
            'Por favor, aguardar a conclus',
            $strMensagem,
            $strAcao . ' deveria orientar o usuario a aguardar o tramite em andamento.'
        );
        $this->assertStringNotContainsString(
            '0044',
            $strMensagem,
            $strAcao . ' nao deveria apresentar o erro cru 0044 do Tramita GOV.BR.'
        );
        $this->assertStringNotContainsString(
            '0047',
            $strMensagem,
            $strAcao . ' nao deveria apresentar o erro cru 0047 do Tramita GOV.BR.'
        );
    }

    private function tentarEnvioExternoDaOrigem(): string
    {
        $this->entrarComo(self::$remetente);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);

        $strMensagem = '';
        try {
            $this->tramitarProcessoExternamente(
                self::$processoTeste['PROTOCOLO'],
                self::$destinatario['REP_ESTRUTURAS'],
                self::$destinatario['NOME_UNIDADE'],
                self::$destinatario['SIGLA_UNIDADE_HIERARQUIA'],
                false,
                null,
                PEN_WAIT_TIMEOUT,
                false,
                true
            );
        } catch (Exception $ex) {
            $strMensagem = $ex->getMessage();
        }

        return $strMensagem;
    }

    /**
     * Situacao 2: a origem envia o processo aberto e, antes de o destino
     * processar as pendencias, tenta novo Envio Externo para o mesmo destino.
     *
     * #[Depends('CenarioBaseTestCase::setUpBeforeClass')]
     */
    public function test_situacao_2_envio_externo_sem_destino_processar_orienta_usuario()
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
            false,
            true
        );

        $this->assertEquals(
            0,
            $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B),
            'Pre-condicao: sem processar pendencias, o processo nao deveria ter chegado ao destino.'
        );
        $this->assertEquals(
            1,
            $this->contarNumerosRegistroNoBanco(CONTEXTO_ORGAO_A),
            'Pre-condicao: o processo deveria ter um unico NRE na origem.'
        );

        $strMensagem = $this->tentarEnvioExternoDaOrigem();

        $this->assertMensagemTramiteEmAndamento($strMensagem, 'O novo Envio Externo');
        $this->assertEquals(
            1,
            $this->contarNumerosRegistroNoBanco(CONTEXTO_ORGAO_A),
            'O novo Envio Externo nao deveria gerar segundo NRE para o mesmo processo e destino.'
        );
    }

    /**
     * Situacao 0: com o processo ja recebido, o destino solicita a sincronizacao
     * e, antes de a origem processar as pendencias, nova sincronizacao e
     * devolucao ficam indisponiveis no destino.
     */
    #[Depends('test_situacao_2_envio_externo_sem_destino_processar_orienta_usuario')]
    public function test_situacao_0_destino_nao_pede_nova_sincronizacao_nem_devolucao()
    {
        $this->processarPendenciasAte(function () {
            return $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B) === 1;
        });

        $this->assertEquals(
            1,
            $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B),
            'Pre-condicao: o processo aberto deveria ter chegado ao destino.'
        );

        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->assertTrue(
            $this->paginaProcesso->validarBotaoExiste('Sincronizar Processo'),
            'Pre-condicao: o botao Sincronizar Processo deveria estar disponivel no destino.'
        );
        $this->solicitarSincronizacaoEConfirmar();

        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->assertFalse(
            $this->paginaProcesso->validarBotaoExiste('Sincronizar Processo'),
            'Com a sincronizacao em andamento, o destino nao deveria poder pedir nova sincronizacao.'
        );
        $this->assertFalse(
            $this->paginaProcesso->validarBotaoExiste('Envio Externo de Processo'),
            'Com a sincronizacao em andamento, o destino nao deveria poder devolver o processo.'
        );
        $this->assertEquals(
            1,
            $this->contarNumerosRegistroNoBanco(CONTEXTO_ORGAO_B),
            'O pedido de sincronizacao nao deveria gerar segundo NRE no destino.'
        );
    }

    /**
     * Situacao 0: antes de processar a sincronizacao solicitada, o Envio
     * Externo da origem para o mesmo destino orienta o usuario.
     */
    #[Depends('test_situacao_0_destino_nao_pede_nova_sincronizacao_nem_devolucao')]
    public function test_situacao_0_envio_externo_da_origem_orienta_usuario()
    {
        $strMensagem = $this->tentarEnvioExternoDaOrigem();

        $this->assertMensagemTramiteEmAndamento($strMensagem, 'O Envio Externo com sincronizacao pendente');
        $this->assertEquals(
            1,
            $this->contarNumerosRegistroNoBanco(CONTEXTO_ORGAO_A),
            'O novo Envio Externo nao deveria gerar segundo NRE para o mesmo processo e destino.'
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
