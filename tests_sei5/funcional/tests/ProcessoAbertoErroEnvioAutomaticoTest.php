<?php

use PHPUnit\Framework\Attributes\Depends;

/**
 * CT-12 (issue #1323), relacionado as issues #1113 e #1118.
 *
 * Erro no envio automatico (sincronizacao de processo aberto) desbloqueia o
 * processo no destino e registra o motivo.
 *
 * Pre-condicao: processo aberto no orgao B, recebido do orgao A (origem da
 * sincronia), com o mapeamento de envio parcial "manter aberto".
 *
 * Variacoes (o orgao B devolve e o orgao A processa a sincronizacao):
 *   - arquivo acima do limite: o B recusa o recebimento. O motivo fica no
 *     andamento de recusa do B e no infra_log do B.
 *   - tipo de documento sem mapeamento de envio no A: o A cancela a
 *     sincronizacao. O motivo fica no andamento de cancelamento do A e no
 *     infra_log do A; o B registra o cancelamento e desbloqueia.
 *   - hipotese legal sem mapeamento de envio no A: mesmo comportamento da
 *     variacao anterior.
 *
 * Ordem de execucao: a variacao do arquivo acima do limite roda primeiro. Os
 * documentos das variacoes seguintes (tipo sem mapeamento) nao existem no B e
 * recusariam o recebimento antes de o limite de tamanho ser avaliado. As
 * variacoes de tipo e de hipotese falham na validacao do A, antes do envio, e
 * por isso nao sao afetadas pelo arquivo grande que ja esta no processo.
 *
 * Execution Groups
 * #[Group('execute_alone_group18')]
 */
class ProcessoAbertoErroEnvioAutomaticoTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;
    public static $processoTeste;

    private const PARAMETRO_ESPECIE_ENVIO = 'PEN_ESPECIE_DOCUMENTAL_PADRAO_ENVIO';
    private const PARAMETRO_LIMITE_TAMANHO = 'SEI_TAM_MB_DOC_EXTERNO';

    private const TAREFA_CANCELADO_ORIGEM = 'PEN_SINC_MULTIPLOS_ORGAOS_CANCELADO_ORIGEM';
    private const TAREFA_CANCELADO_DESTINO = 'PEN_SINC_MULTIPLOS_ORGAOS_CANCELADO';
    private const TAREFA_RECUSA_DESTINO = 'PEN_SINC_MULTIPLOS_ORGAOS_RECUSA';

    private const CICLOS_PENDENCIAS = 12;

    /**
     * Encerra a sessao nos dois orgaos, para o proximo login comecar limpo.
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
     * Encerra as sessoes abertas e acessa o sistema no orgao informado.
     *
     * @param array $arrOrgao Contexto do orgao (URL, unidade, login e senha).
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
     * Cadastra o Mapeamento de Envio Parcial para o orgao contrapartida, pela tela, e
     * ajusta a opcao de manter o processo aberto (sin_multiplos_orgaos) direto no banco.
     *
     * @param array  $arrContrapartida Contexto do orgao que recebe o mapeamento.
     * @param string $strContexto      Contexto do banco em que o mapeamento foi gravado.
     * @param bool   $bolAtivar        Se a opcao de manter o processo aberto fica ativa.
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
    }

    /**
     * Um ciclo de pendencias em cada orgao: o A processa o pedido de sincronizacao
     * e o B processa o cancelamento ou a recusa.
     *
     * @return void
     */
    private function executarCicloPendencias(): void
    {
        foreach (array('org1-database', 'org2-database') as $strHost) {
            putenv('DATABASE_HOST=' . $strHost);
            $this->executarTramitarPendenciasSimples();
        }
        sleep(3);
    }

    /**
     * Executa ciclos de pendencias ate a condicao ser verdadeira; falha o teste se ela
     * nao for atendida dentro do limite de ciclos.
     *
     * @param callable $callbackCondicao  Retorna true quando o resultado esperado foi atingido.
     * @param string   $strMensagemFalha  Mensagem exibida se o tempo se esgotar.
     *
     * @return void
     */
    private function aguardarAte(callable $callbackCondicao, string $strMensagemFalha): void
    {
        for ($i = 0; $i < self::CICLOS_PENDENCIAS; $i++) {
            $this->executarCicloPendencias();
            if ($callbackCondicao()) {
                return;
            }
        }

        $this->fail($strMensagemFalha);
    }

    /**
     * Conta os andamentos de uma tarefa do modulo, no processo de teste, cujo atributo
     * contem o trecho informado.
     *
     * @param string $strContexto Contexto do banco (orgao) consultado.
     * @param string $strTarefa   Identificador da tarefa do modulo (id_tarefa_modulo).
     * @param string $strAtributo Nome do atributo do andamento (por exemplo MOTIVO_RECUSA).
     * @param string $strTrecho   Trecho esperado no valor do atributo, sem acentos.
     *
     * @return int
     */
    private function contarAndamentos(
        string $strContexto,
        string $strTarefa,
        string $strAtributo,
        string $strTrecho
    ): int {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select count(distinct a.id_atividade) as total
               from atividade a
               join tarefa t on t.id_tarefa = a.id_tarefa
               join atributo_andamento aa on aa.id_atividade = a.id_atividade
              where a.id_protocolo = (select id_protocolo from protocolo where protocolo_formatado = ?)
                and t.id_tarefa_modulo = ?
                and aa.nome = ?
                and aa.valor like ?',
            array(self::$processoTeste['PROTOCOLO'], $strTarefa, $strAtributo, '%' . $strTrecho . '%')
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    /**
     * Conta os registros de erro no infra_log que contem o trecho (e o protocolo, se informado).
     *
     * @param string      $strContexto  Contexto do banco (orgao) consultado.
     * @param string      $strTrecho    Trecho esperado no texto do log, sem acentos.
     * @param string|null $strProtocolo Protocolo que deve constar no texto, quando houver.
     *
     * @return int
     */
    private function contarLogsErro(string $strContexto, string $strTrecho, ?string $strProtocolo = null): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select count(*) as total from infra_log where sta_tipo = ? and texto_log like ? and texto_log like ?',
            array('E', '%' . $strTrecho . '%', '%' . ($strProtocolo ?? '') . '%')
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    /**
     * Consulta o estado do processo de teste no orgao (0 = normal; 4 = bloqueado).
     *
     * @param string $strContexto Contexto do banco (orgao) consultado.
     *
     * @return int Estado do processo, ou -1 se ele nao for encontrado.
     */
    private function consultarEstadoProcesso(string $strContexto): int
    {
        $objBanco = new DatabaseUtils($strContexto);
        $arrResultado = $objBanco->query(
            'select sta_estado from protocolo where protocolo_formatado = ?',
            array(self::$processoTeste['PROTOCOLO'])
        );

        return empty($arrResultado) ? -1 : (int) $arrResultado[0]['STA_ESTADO'];
    }

    /**
     * Inclui um documento externo no processo de teste, no banco do orgao A.
     *
     * @param array $arrDocumento Dados do documento externo.
     *
     * @return void
     */
    private function cadastrarDocumentoNoRemetente(array $arrDocumento): void
    {
        putenv('DATABASE_HOST=org1-database');
        $objProtocoloDTO = $this->consultarProcessoFixture(
            self::$processoTeste['PROTOCOLO'],
            ProtocoloRN::$TP_PROCEDIMENTO
        );
        $this->cadastrarDocumentoExternoFixture($arrDocumento, $objProtocoloDTO->getDblIdProtocolo());
    }

    /**
     * O orgao B devolve o processo ao orgao A (origem da sincronia) pela tela de envio externo.
     *
     * @return void
     */
    private function devolverProcessoPeloDestinatario(): void
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);
        $this->tramitarProcessoExternamenteMultiplosOrgaoDestinatario(false);
    }

    /**
     * Valida, pela tela do orgao B, que o processo segue aberto e desbloqueado.
     *
     * @return void
     */
    private function validarProcessoAbertoEDesbloqueadoNoDestinatario(): void
    {
        $this->entrarComo(self::$destinatario);
        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);
        $this->assertTrue(
            $this->paginaProcesso->processoAberto(),
            'O processo deveria continuar aberto no orgao B.'
        );
        $this->assertFalse(
            $this->paginaProcesso->processoBloqueado(),
            'O processo deveria estar desbloqueado no orgao B.'
        );
    }

    /**
     * Verificacoes comuns as variacoes em que o A cancela a sincronizacao: andamento e
     * infra_log no A, cancelamento registrado no B e processo desbloqueado no B.
     *
     * @param string $strTrechoMotivo             Trecho do motivo esperado, sem acentos.
     * @param int    $intCanceladosOrigemAntes    Andamentos de cancelamento no A antes da variacao.
     * @param int    $intCanceladosDestinoAntes   Andamentos de cancelamento no B antes da variacao.
     *
     * @return void
     */
    private function validarCancelamentoNaOrigem(
        string $strTrechoMotivo,
        int $intCanceladosOrigemAntes,
        int $intCanceladosDestinoAntes
    ): void {
        $strProtocolo = self::$processoTeste['PROTOCOLO'];

        $this->aguardarAte(
            function () use ($strTrechoMotivo, $intCanceladosOrigemAntes, $intCanceladosDestinoAntes) {
                return $this->contarAndamentos(
                    CONTEXTO_ORGAO_A,
                    self::TAREFA_CANCELADO_ORIGEM,
                    'MOTIVO_CANCELAMENTO',
                    $strTrechoMotivo
                ) > $intCanceladosOrigemAntes
                    && $this->contarAndamentos(
                        CONTEXTO_ORGAO_B,
                        self::TAREFA_CANCELADO_DESTINO,
                        'MOTIVO_RECUSA',
                        'cancelada pelo sistema de origem'
                    ) > $intCanceladosDestinoAntes
                    && $this->consultarEstadoProcesso(CONTEXTO_ORGAO_B) === 0;
            },
            'A sincronizacao nao foi cancelada na origem e desbloqueada no destino no tempo esperado.'
        );

        // Origem da sincronia (A): o motivo agora tambem fica no andamento.
        $this->assertGreaterThan(
            $intCanceladosOrigemAntes,
            $this->contarAndamentos(
                CONTEXTO_ORGAO_A,
                self::TAREFA_CANCELADO_ORIGEM,
                'MOTIVO_CANCELAMENTO',
                $strTrechoMotivo
            ),
            'O andamento de cancelamento da sincronizacao, com o motivo, nao foi registrado no orgao A.'
        );

        // E continua registrado no infra_log do A.
        $this->assertGreaterThan(
            0,
            $this->contarLogsErro(CONTEXTO_ORGAO_A, $strTrechoMotivo, $strProtocolo),
            'O motivo da falha nao foi registrado no infra_log do orgao A.'
        );
        $this->assertGreaterThan(
            0,
            $this->contarLogsErro(CONTEXTO_ORGAO_A, 'cancelada', $strProtocolo),
            'O infra_log do orgao A deveria indicar que a tramitacao externa foi cancelada.'
        );

        // Destino (B): processo desbloqueado e cancelamento registrado.
        $this->assertSame(
            0,
            $this->consultarEstadoProcesso(CONTEXTO_ORGAO_B),
            'O processo deveria estar desbloqueado no orgao B.'
        );
        $this->validarProcessoAbertoEDesbloqueadoNoDestinatario();
    }

    /**
     * Pre-condicao: o A envia o processo aberto ao B, com a opcao de manter o processo aberto,
     * e o B recebe o processo com o documento externo.
     *
     * #[Depends('CenarioBaseTestCase::setUpBeforeClass')]
     *
     * @return void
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

        $this->entrarComo(self::$destinatario);
        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);
        $arrDocumentos = $this->paginaProcesso->listarDocumentos();
        $this->assertEquals(
            1,
            is_array($arrDocumentos) ? count($arrDocumentos) : 0,
            'Pre-condicao: o destino deveria ter recebido o processo com o documento externo.'
        );
    }

    /**
     * Variacao: arquivo acima do limite. O B recusa o recebimento e registra o motivo
     * no andamento e no infra_log, e o processo fica desbloqueado e aberto no B.
     *
     * @return void
     */
    #[Depends('test_enviar_processo_aberto_para_o_destino')]
    public function test_arquivo_acima_do_limite_desbloqueia_e_registra_motivo()
    {
        $objBancoB = new DatabaseUtils(CONTEXTO_ORGAO_B);
        $arrLimite = $objBancoB->query(
            'select valor from infra_parametro where nome = ?',
            array(self::PARAMETRO_LIMITE_TAMANHO)
        );
        $this->assertNotEmpty($arrLimite, 'Pre-condicao: parametro de limite de tamanho nao encontrado no B.');
        $strLimiteOriginal = $arrLimite[0]['VALOR'];

        $strTrechoMotivo = 'geral permitido para documentos externos';
        $intRecusasAntes = $this->contarAndamentos(
            CONTEXTO_ORGAO_B,
            self::TAREFA_RECUSA_DESTINO,
            'MOTIVO_RECUSA',
            $strTrechoMotivo
        );

        try {
            // Reducao do limite de tamanho de documento externo no destino.
            $objBancoB->execute(
                'update infra_parametro set valor = ? where nome = ?',
                array(2, self::PARAMETRO_LIMITE_TAMANHO)
            );

            $arrDoc = $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_003.pdf');
            $this->cadastrarDocumentoNoRemetente($arrDoc);

            $this->devolverProcessoPeloDestinatario();

            $this->aguardarAte(
                function () use ($strTrechoMotivo, $intRecusasAntes) {
                    return $this->contarAndamentos(
                        CONTEXTO_ORGAO_B,
                        self::TAREFA_RECUSA_DESTINO,
                        'MOTIVO_RECUSA',
                        $strTrechoMotivo
                    ) > $intRecusasAntes
                        && $this->consultarEstadoProcesso(CONTEXTO_ORGAO_B) === 0;
                },
                'O destino nao recusou o arquivo acima do limite e desbloqueou o processo no tempo esperado.'
            );
        } finally {
            $objBancoB->execute(
                'update infra_parametro set valor = ? where nome = ?',
                array($strLimiteOriginal, self::PARAMETRO_LIMITE_TAMANHO)
            );
        }

        $this->assertGreaterThan(
            $intRecusasAntes,
            $this->contarAndamentos(
                CONTEXTO_ORGAO_B,
                self::TAREFA_RECUSA_DESTINO,
                'MOTIVO_RECUSA',
                $strTrechoMotivo
            ),
            'O andamento de recusa, com o motivo, nao foi registrado no orgao B.'
        );
        $this->assertGreaterThan(
            0,
            $this->contarLogsErro(CONTEXTO_ORGAO_B, $strTrechoMotivo),
            'O motivo da recusa nao foi registrado no infra_log do orgao B.'
        );
        $this->validarProcessoAbertoEDesbloqueadoNoDestinatario();
    }

    /**
     * Variacao: tipo de documento sem mapeamento de envio no A. O A cancela a sincronizacao e
     * registra o motivo no andamento e no infra_log; o B desbloqueia o processo.
     *
     * @return void
     */
    #[Depends('test_arquivo_acima_do_limite_desbloqueia_e_registra_motivo')]
    public function test_tipo_documento_nao_mapeado_desbloqueia_e_registra_motivo()
    {
        $strTrechoMotivo = 'mapeamento de envio para';
        $intOrigemAntes = $this->contarAndamentos(
            CONTEXTO_ORGAO_A,
            self::TAREFA_CANCELADO_ORIGEM,
            'MOTIVO_CANCELAMENTO',
            $strTrechoMotivo
        );
        $intDestinoAntes = $this->contarAndamentos(
            CONTEXTO_ORGAO_B,
            self::TAREFA_CANCELADO_DESTINO,
            'MOTIVO_RECUSA',
            'cancelada pelo sistema de origem'
        );

        // Especie padrao de envio vazia no A: o tipo sem mapeamento passa a ser barrado.
        $objBancoA = new DatabaseUtils(CONTEXTO_ORGAO_A);
        $arrEspecie = $objBancoA->query(
            'select valor from md_pen_parametro where nome = ?',
            array(self::PARAMETRO_ESPECIE_ENVIO)
        );
        $this->assertNotEmpty($arrEspecie, 'Pre-condicao: parametro da especie padrao de envio nao encontrado.');
        $strEspecieOriginal = $arrEspecie[0]['VALOR'];

        try {
            $objBancoA->execute(
                'update md_pen_parametro set valor = ? where nome = ?',
                array(null, self::PARAMETRO_ESPECIE_ENVIO)
            );

            $arrDoc = $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_pequeno_B.pdf');
            $arrDoc['TIPO_DOCUMENTO'] = self::$remetente['TIPO_DOCUMENTO_NAO_MAPEADO'];
            $this->cadastrarDocumentoNoRemetente($arrDoc);

            $this->devolverProcessoPeloDestinatario();
            $this->validarCancelamentoNaOrigem($strTrechoMotivo, $intOrigemAntes, $intDestinoAntes);
        } finally {
            $objBancoA->execute(
                'update md_pen_parametro set valor = ? where nome = ?',
                array($strEspecieOriginal, self::PARAMETRO_ESPECIE_ENVIO)
            );
        }
    }

    /**
     * Variacao: hipotese legal sem mapeamento de envio no A. O A cancela a sincronizacao e
     * registra o motivo no andamento e no infra_log; o B desbloqueia o processo.
     *
     * @return void
     */
    #[Depends('test_tipo_documento_nao_mapeado_desbloqueia_e_registra_motivo')]
    public function test_hipotese_legal_nao_mapeada_desbloqueia_e_registra_motivo()
    {
        $strTrechoMotivo = 'tese legal';
        $intOrigemAntes = $this->contarAndamentos(
            CONTEXTO_ORGAO_A,
            self::TAREFA_CANCELADO_ORIGEM,
            'MOTIVO_CANCELAMENTO',
            $strTrechoMotivo
        );
        $intDestinoAntes = $this->contarAndamentos(
            CONTEXTO_ORGAO_B,
            self::TAREFA_CANCELADO_DESTINO,
            'MOTIVO_RECUSA',
            'cancelada pelo sistema de origem'
        );

        $objBancoA = new DatabaseUtils(CONTEXTO_ORGAO_A);

        // Hipotese legal "Informacao Pessoal" (a mesma usada nos demais testes de hipotese nao mapeada).
        $arrHipotese = $objBancoA->query(
            'select id_hipotese_legal from hipotese_legal where nome like ?',
            array('Informa%o Pessoal%')
        );
        $this->assertNotEmpty($arrHipotese, 'Pre-condicao: hipotese legal de teste nao encontrada no A.');
        $numIdHipotese = (int) $arrHipotese[0]['ID_HIPOTESE_LEGAL'];

        $arrMapeamento = $objBancoA->query(
            'select id_mapeamento, id_hipotese_legal, id_hipotese_legal_pen, tipo, sin_ativo
               from md_pen_rel_hipotese_legal
              where tipo = ? and id_hipotese_legal = ?',
            array('E', $numIdHipotese)
        );

        try {
            // Remove o mapeamento de envio da hipotese (restaurado em seguida).
            $objBancoA->execute(
                'delete from md_pen_rel_hipotese_legal where tipo = ? and id_hipotese_legal = ?',
                array('E', $numIdHipotese)
            );

            // Documento externo restrito, com a hipotese sem mapeamento.
            $arrDoc = $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_pequeno_A.pdf');
            $this->cadastrarDocumentoNoRemetente($arrDoc);

            $arrIdDocumento = $objBancoA->query(
                'select max(id_documento) as id_documento from documento
                  where id_procedimento = (select id_protocolo from protocolo where protocolo_formatado = ?)',
                array(self::$processoTeste['PROTOCOLO'])
            );
            $this->assertNotEmpty(
                $arrIdDocumento[0]['ID_DOCUMENTO'],
                'Pre-condicao: documento de teste nao encontrado.'
            );
            $objBancoA->execute(
                'update protocolo set sta_nivel_acesso_local = ?, sta_nivel_acesso_global = ?, id_hipotese_legal = ?
                  where id_protocolo = ?',
                array(
                    ProtocoloRN::$NA_RESTRITO,
                    ProtocoloRN::$NA_RESTRITO,
                    $numIdHipotese,
                    $arrIdDocumento[0]['ID_DOCUMENTO'],
                )
            );

            $this->devolverProcessoPeloDestinatario();
            $this->validarCancelamentoNaOrigem($strTrechoMotivo, $intOrigemAntes, $intDestinoAntes);
        } finally {
            foreach ($arrMapeamento as $arrLinha) {
                $objBancoA->execute(
                    'insert into md_pen_rel_hipotese_legal
                        (id_mapeamento, id_hipotese_legal, id_hipotese_legal_pen, tipo, sin_ativo)
                     values (?, ?, ?, ?, ?)',
                    array(
                        $arrLinha['ID_MAPEAMENTO'],
                        $arrLinha['ID_HIPOTESE_LEGAL'],
                        $arrLinha['ID_HIPOTESE_LEGAL_PEN'],
                        $arrLinha['TIPO'],
                        $arrLinha['SIN_ATIVO'],
                    )
                );
            }
        }
    }

    /**
     * Remove os Mapeamentos de Envio Parcial criados pelo teste nos dois orgaos.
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
