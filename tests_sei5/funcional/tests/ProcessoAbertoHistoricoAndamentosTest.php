<?php

use PHPUnit\Framework\Attributes\Depends;

/**
 * CT-22 - #1336 (relacionado a #1019 e #1189): andamentos da sincronizacao de
 * processo aberto para multiplos orgaos.
 *
 * Exercita o ciclo pedido pela issue e confere, no historico dos DOIS orgaos,
 * que cada etapa aparece com o texto exato e sem problema de acentuacao:
 *
 *   1. Envio aberto      (ORG1 -> ORG2)
 *   2. Pedido manual     (ORG2 aciona "Sincronizar Processo")
 *   3. Recebimento       (ORG1 recebe o pedido)
 *   4. Sucesso           (ORG1 conclui a sincronizacao)
 *   5. Devolucao         (ORG2 devolve; cadeia de envio automatico)
 *
 * COMO A CONFERENCIA E FEITA
 * O texto esperado NAO fica duplicado em assercoes soltas. Para cada atividade
 * do processo cujo id_tarefa_modulo contenha MULTIPLOS_ORGAOS, o teste monta o
 * texto a partir do proprio catalogo (tarefa.nome) e dos atributos gravados
 * (atributo_andamento), e exige esse texto, igual, dentro da tela Consultar
 * Andamento daquele orgao. Com isso uma so assercao cobre as tres falhas que a
 * issue descreve:
 *
 *   - andamento ausente       -> nao ha linha no banco para a tarefa da etapa;
 *   - atributo nao substituido -> sobra @UNIDADE@/@REPOSITORIO@ no texto;
 *   - acentuacao quebrada      -> o texto correto nao esta na tela (e o
 *                                 diagnostico aponta a variante corrompida).
 *
 * O catalogo da issue e conferido a parte, em
 * test_catalogo_de_andamentos_com_texto_exato, porque o instalador so cadastra
 * tarefa nova (ver $fnCadastrar em sei_atualizar_versao_modulo_pen.php: insere
 * apenas quando contar() == 0). Em base ja instalada o texto antigo permanece,
 * e e exatamente esse desvio que a issue relata.
 *
 * DUAS TAREFAS DA LISTA DA ISSUE NUNCA SAO LANCADAS
 * PEN_SINC_MULTIPLOS_ORGAOS_SUCESSO ("A sincronizacao foi concluida com
 * sucesso") e PEN_PROCESSO_AUTO_ENVIO_MULTIPLOS_ORGAOS ("Processo de envio
 * automatico realizado para multiplos orgaos") estao cadastradas, mas nenhum
 * ponto do modulo as grava. O que o historico traz no lugar e, respectivamente,
 * PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_SUCESSO ("Pedido de sincronizacao multiplos
 * orgaos realizada com sucesso") e PEN_ENVIO_MULTIPLOS_ORGAOS_REMETENTE
 * ("Envio de processo multiplos orgaos para o remetente"). Por isso o ciclo
 * cobra as tarefas que o codigo realmente lanca, e o catalogo cobra a lista da
 * issue - a diferenca de redacao fica registrada aqui ate ser alinhada.
 *
 * Configuracao proposital (mesma do ProcessoAbertoSincronizacaoFluxoTest): a
 * flag sin_multiplos_orgaos fica 'S' so na ORIGEM. O array EnvioMultiplosOrgaos
 * lista quem RECEBE, entao a unidade de origem nunca esta nele; habilitar os
 * dois lados mascara defeitos de devolucao.
 *
 * Execution Groups
 * #[Group('execute_alone_group9')]
 */
class ProcessoAbertoHistoricoAndamentosTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;
    public static $processoTeste;

    /**
     * Lista da issue: id_tarefa_modulo => texto exato que o instalador cadastra.
     * Os dois marcados abaixo estao cadastrados mas nunca sao lancados (ver o
     * cabecalho da classe).
     */
    private function catalogoDaIssue(): array
    {
        return array(
            'PEN_ENVIO_MULTIPLOS_ORGAOS'
                => 'Envio de processo múltiplos órgãos - @PROTOCOLO_FORMATADO@',
            'PEN_RECEBIMENTO_MULTIPLOS_ORGAOS'
                => 'Recebimento de processo múltiplos órgãos - @PROTOCOLO_FORMATADO@',
            'PEN_PEDIDO_SINC_MANUAL_MULTIPLOS_ORGAOS'
                => 'Pedido de sincronização manual múltiplos órgãos - @UNIDADE@ - @REPOSITORIO@',
            'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_RECEBIDO'
                => 'Pedido de sincronização múltiplos órgãos recebida - @PROTOCOLO_FORMATADO@',
            // nunca lancada - ver cabecalho
            'PEN_SINC_MULTIPLOS_ORGAOS_SUCESSO'
                => 'A sincronização foi concluída com sucesso - @PROTOCOLO_FORMATADO@',
            'PEN_PEDIDO_AUTO_ENVIO_MULTIPLOS_ORGAOS'
                => 'Pedido envio automático de processo para múltiplos órgãos - @PROTOCOLO_FORMATADO@',
            // nunca lancada - ver cabecalho
            'PEN_PROCESSO_AUTO_ENVIO_MULTIPLOS_ORGAOS'
                => 'Processo de envio automático realizado para múltiplos órgãos - @PROTOCOLO_FORMATADO@',
        );
    }

    /**
     * Tarefas que a devolucao e a cadeia de envio automatico lancam NO DESTINO.
     *
     * A cadeia: o destino devolve pela tela de envio e grava PEDIDO_SINC
     * (pen_procedimento_expedir.php:447 -> SincronizacaoExpedirProcedimentoRN::
     * sincronizarControlado); a origem reenvia; ao receber de volta, o destino
     * cai em adicionarAtividadeTramiteMultiplosOrgao com ultimo andamento
     * PEDIDO_SINC e grava PEDIDO_AUTO_ENVIO, que vira pendencia em
     * PendenciasEnvioTramiteRN::obterPendenciasAutomaticasMultiplosOrgaos e
     * termina em ENVIO_MULTIPLOS_ORGAOS_REMETENTE.
     *
     * Quantos passos a cadeia avanca por execucao depende da fila, entao o
     * teste exige que ALGUMA delas apareca a mais e confere o texto exato das
     * que aparecerem, em vez de fixar um ramo da maquina de estados.
     */
    private function tarefasDeEnvioAutomatico(): array
    {
        return array(
            'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS',
            'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_CONCLUIR',
            'PEN_PEDIDO_AUTO_ENVIO_MULTIPLOS_ORGAOS',
            'PEN_PEDIDO_AUTO_ENVIO_MULTIPLOS_ORGAOS_CONCLUIR',
            'PEN_PEDIDO_ENVIO_MULTIPLOS_ORGAOS',
            'PEN_ENVIO_MULTIPLOS_ORGAOS_REMETENTE',
        );
    }

    // ------------------------------------------------------------------
    // Texto: normalizacao e diagnostico de acentuacao
    // ------------------------------------------------------------------

    /**
     * Devolve o texto em UTF-8.
     *
     * As fontes da suite estao em ISO-8859-1, entao os literais desta classe
     * chegam em latin-1; ja o Selenium e, dependendo do charset da conexao, o
     * PDO devolvem UTF-8. Converter as cegas corromperia o que ja esta certo -
     * daqui a checagem antes.
     */
    private function utf8(string $strTexto): string
    {
        return mb_check_encoding($strTexto, 'UTF-8')
            ? $strTexto
            : mb_convert_encoding($strTexto, 'UTF-8', 'ISO-8859-1');
    }

    /**
     * Normaliza para comparar com o texto da tela: UTF-8 e espacos colapsados.
     * getText() do Selenium traz quebras e espacos do layout, que nao fazem
     * parte do andamento.
     */
    private function normalizar(string $strTexto): string
    {
        return trim(preg_replace('/\s+/u', ' ', $this->utf8($strTexto)));
    }

    /**
     * Procura no historico o mesmo texto em alguma forma corrompida e descreve
     * o que achou. Serve so para a mensagem de falha: sem isto, "texto nao
     * encontrado" nao distingue andamento ausente de acentuacao quebrada.
     *
     * As variantes sao DERIVADAS do texto correto, nunca escritas como
     * literal - em arquivo latin-1 um literal "Ãº" teria os mesmos bytes do
     * "ú" correto em UTF-8 e casaria com todo texto integro.
     */
    private function diagnosticarAcentuacao(string $strHistorico, string $strTextoEsperado): string
    {
        $arrVariantes = array(
            'dupla codificacao (UTF-8 lido como ISO-8859-1)'
                => mb_convert_encoding($strTextoEsperado, 'UTF-8', 'ISO-8859-1'),
            'acentos trocados por interrogacao'
                => preg_replace('/[^\x00-\x7F]/u', '?', $strTextoEsperado),
            'acentos trocados pelo caractere de substituicao'
                => preg_replace('/[^\x00-\x7F]/u', "\xEF\xBF\xBD", $strTextoEsperado),
        );

        foreach ($arrVariantes as $strRotulo => $strVariante) {
            if ($strVariante !== $strTextoEsperado && strpos($strHistorico, $strVariante) !== false) {
                return ' ACENTUACAO: a tela traz o mesmo andamento com ' . $strRotulo
                    . ' -> "' . $strVariante . '".';
            }
        }

        return '';
    }

    /**
     * Aponta onde a tela deixa de bater com o texto esperado.
     *
     * Procura o maior prefixo do texto esperado que ainda aparece no historico
     * e mostra o que vem depois dele na tela. Numa falha de acentuacao o
     * prefixo para exatamente no caractere acentuado, o que distingue "o
     * andamento nao foi lancado" de "o andamento saiu com o texto errado".
     */
    private function trechoDivergente(string $strHistorico, string $strTexto): string
    {
        $numTamanho = 0;
        for ($i = 1; $i <= mb_strlen($strTexto); $i++) {
            if (mb_strpos($strHistorico, mb_substr($strTexto, 0, $i)) === false) {
                break;
            }
            $numTamanho = $i;
        }

        if ($numTamanho === 0) {
            return ' A tela nao traz nem o inicio desse texto.';
        }

        $strPrefixo = mb_substr($strTexto, 0, $numTamanho);
        $numPosicao = (int) mb_strpos($strHistorico, $strPrefixo);

        return ' A tela confere ate "' . $strPrefixo . '" e segue com "'
            . mb_substr($strHistorico, $numPosicao + $numTamanho, 60) . '".';
    }

    // ------------------------------------------------------------------
    // Banco: andamentos de multiplos orgaos do processo
    // ------------------------------------------------------------------

    /**
     * Monta, a partir do banco do orgao, o texto que cada andamento de
     * multiplos orgaos deve exibir: tarefa.nome com os atributos de
     * atributo_andamento substituidos, na mesma ordem em que o SEI monta.
     *
     * @return array<int,array{MODULO:string,TEXTO:string}>
     */
    private function listarAndamentosMultiplosOrgaos(string $strContexto): array
    {
        $objBanco = new DatabaseUtils($strContexto);

        $arrAtividades = $objBanco->query(
            'select a.id_atividade, t.id_tarefa_modulo, t.nome
               from atividade a
              inner join tarefa t on t.id_tarefa = a.id_tarefa
              where a.id_protocolo = (select id_protocolo from protocolo
                                       where protocolo_formatado = ?)
              order by a.dth_abertura, a.id_atividade',
            array(self::$processoTeste['PROTOCOLO'])
        );

        $arrAndamentos = array();

        foreach ($arrAtividades as $arrAtividade) {
            $strModulo = trim((string) $arrAtividade['ID_TAREFA_MODULO']);

            // Filtro em PHP, nao no LIKE: evita depender de escape de curinga
            // nos tres bancos suportados pela suite.
            if (strpos($strModulo, 'MULTIPLOS_ORGAOS') === false) {
                continue;
            }

            $strTexto = $this->utf8((string) $arrAtividade['NOME']);

            $arrAtributos = $objBanco->query(
                'select nome, valor from atributo_andamento where id_atividade = ?',
                array($arrAtividade['ID_ATIVIDADE'])
            );

            foreach ($arrAtributos as $arrAtributo) {
                $strTexto = str_replace(
                    '@' . trim((string) $arrAtributo['NOME']) . '@',
                    $this->utf8((string) $arrAtributo['VALOR']),
                    $strTexto
                );
            }

            $arrAndamentos[] = array(
                'MODULO' => $strModulo,
                'TEXTO' => $this->normalizar($strTexto),
            );
        }

        return $arrAndamentos;
    }

    private function contarAndamentos(string $strContexto, string $strIdTarefaModulo): int
    {
        $objBanco = new DatabaseUtils($strContexto);

        $arrResultado = $objBanco->query(
            'select count(*) as total
               from atividade a
              inner join tarefa t on t.id_tarefa = a.id_tarefa
              where a.id_protocolo = (select id_protocolo from protocolo
                                       where protocolo_formatado = ?)
                and t.id_tarefa_modulo = ?',
            array(self::$processoTeste['PROTOCOLO'], $strIdTarefaModulo)
        );

        return empty($arrResultado) ? 0 : (int) $arrResultado[0]['TOTAL'];
    }

    /**
     * Dump dos andamentos dos dois orgaos, para a mensagem de falha. Sem ele a
     * falha so diz que faltou uma tarefa, sem mostrar em que ponto do ciclo o
     * processo parou.
     */
    private function descreverAndamentos(): string
    {
        $arrLinhas = array();

        foreach (array(CONTEXTO_ORGAO_A => 'ORG1', CONTEXTO_ORGAO_B => 'ORG2') as $strContexto => $strRotulo) {
            try {
                $arrAndamentos = $this->listarAndamentosMultiplosOrgaos($strContexto);
                if (empty($arrAndamentos)) {
                    $arrLinhas[] = $strRotulo . ': <nenhum andamento de multiplos orgaos>';
                    continue;
                }
                foreach ($arrAndamentos as $arrAndamento) {
                    $arrLinhas[] = $strRotulo . ': ' . $arrAndamento['MODULO']
                        . ' -> "' . $arrAndamento['TEXTO'] . '"';
                }
            } catch (\Exception $e) {
                $arrLinhas[] = $strRotulo . ': <falha ao consultar: ' . $e->getMessage() . '>';
            }
        }

        return PHP_EOL . 'Andamentos registrados:' . PHP_EOL . implode(PHP_EOL, $arrLinhas);
    }

    /**
     * Roda as pendencias ate o andamento da etapa existir no banco do orgao.
     * Espera por CONDICAO: dentro da suite a fila chega com as pendencias das
     * classes anteriores e o tramite desta entra atras de todas elas.
     */
    private function aguardarAndamento(string $strContexto, string $strIdTarefaModulo): void
    {
        $this->processarPendenciasAte(function () use ($strContexto, $strIdTarefaModulo) {
            return $this->contarAndamentos($strContexto, $strIdTarefaModulo) > 0;
        });

        $this->assertGreaterThan(
            0,
            $this->contarAndamentos($strContexto, $strIdTarefaModulo),
            'O andamento ' . $strIdTarefaModulo . ' nao foi lancado no historico de '
                . $strContexto . '.' . $this->descreverAndamentos()
        );
    }

    /**
     * Contagem atual de cada tarefa informada, para servir de linha de base.
     *
     * @return array<string,int>
     */
    private function contarAndamentosPorTarefa(string $strContexto, array $arrIdTarefaModulo): array
    {
        $arrContagem = array();

        foreach ($arrIdTarefaModulo as $strIdTarefaModulo) {
            $arrContagem[$strIdTarefaModulo] = $this->contarAndamentos($strContexto, $strIdTarefaModulo);
        }

        return $arrContagem;
    }

    /**
     * Roda as pendencias ate alguma tarefa da linha de base aparecer A MAIS, e
     * devolve as que cresceram.
     *
     * Espera por CRESCIMENTO, nao por existencia: PEN_PEDIDO_ENVIO_MULTIPLOS_ORGAOS
     * ja foi lancado na etapa do pedido manual, entao "existe" nao provaria nada
     * nesta etapa - o teste passaria sem a devolucao ter acontecido.
     *
     * @param  array<string,int> $arrBaseline
     * @return array<int,string>
     */
    private function aguardarNovoAndamento(string $strContexto, array $arrBaseline): array
    {
        $fnNovos = function () use ($strContexto, $arrBaseline) {
            $arrNovos = array();
            foreach ($arrBaseline as $strIdTarefaModulo => $numAntes) {
                if ($this->contarAndamentos($strContexto, $strIdTarefaModulo) > $numAntes) {
                    $arrNovos[] = $strIdTarefaModulo;
                }
            }
            return $arrNovos;
        };

        $this->processarPendenciasAte(function () use ($fnNovos) {
            return !empty($fnNovos());
        });

        $arrNovos = $fnNovos();

        $this->assertNotEmpty(
            $arrNovos,
            'A devolucao nao lancou nenhum andamento novo em ' . $strContexto
                . '. Esperado crescer alguma de: ' . implode(', ', array_keys($arrBaseline)) . '.'
                . $this->descreverAndamentos()
        );

        return $arrNovos;
    }

    // ------------------------------------------------------------------
    // Tela: historico e assercoes
    // ------------------------------------------------------------------

    private function lerHistorico(array $arrOrgao): string
    {
        $this->entrarComo($arrOrgao);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->paginaProcesso->navegarParaConsultarAndamentos();

        return $this->normalizar($this->paginaConsultarAndamentos->getVisualizacaoBody());
    }

    /**
     * Confere, para cada tarefa informada, que o andamento existe e que a tela
     * traz o texto montado a partir do catalogo, igual.
     */
    private function assertAndamentosNoHistorico(array $arrOrgao, string $strContexto, array $arrIdTarefaModulo): void
    {
        $strHistorico = $this->lerHistorico($arrOrgao);
        $arrAndamentos = $this->listarAndamentosMultiplosOrgaos($strContexto);

        foreach ($arrIdTarefaModulo as $strIdTarefaModulo) {
            $arrTextos = array();
            foreach ($arrAndamentos as $arrAndamento) {
                if ($arrAndamento['MODULO'] === $strIdTarefaModulo) {
                    $arrTextos[] = $arrAndamento['TEXTO'];
                }
            }

            $this->assertNotEmpty(
                $arrTextos,
                'O andamento ' . $strIdTarefaModulo . ' nao existe no historico de ' . $strContexto . '.'
                    . $this->descreverAndamentos()
            );

            // O ultimo: em ciclo repetido a mesma tarefa aparece mais de uma vez.
            $this->assertTextoNoHistorico($strHistorico, (string) end($arrTextos), $strIdTarefaModulo, $strContexto);
        }
    }

    private function assertTextoNoHistorico(
        string $strHistorico,
        string $strTexto,
        string $strIdTarefaModulo,
        string $strContexto
    ): void {
        $this->assertDoesNotMatchRegularExpression(
            '/@[A-Z_]+@/',
            $strTexto,
            'Atributo de andamento nao substituido em ' . $strIdTarefaModulo . ' (' . $strContexto
                . '): "' . $strTexto . '". A tarefa foi lancada sem gravar o atributo que o texto exige.'
        );

        $this->assertStringContainsString(
            $strTexto,
            $strHistorico,
            'O historico de ' . $strContexto . ' nao traz o texto exato de ' . $strIdTarefaModulo
                . ': "' . $strTexto . '".'
                . $this->diagnosticarAcentuacao($strHistorico, $strTexto)
                . $this->trechoDivergente($strHistorico, $strTexto)
        );
    }

    // ------------------------------------------------------------------
    // Apoio ao cenario (mesmos helpers do ProcessoAbertoSincronizacaoFluxoTest)
    // ------------------------------------------------------------------

    /**
     * Cria o Mapeamento de Envio Parcial para a contraparte.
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

    /**
     * Abre o processo e so segue quando a arvore terminou de montar.
     * abrirProcesso() nao confere o resultado: sob carga de suite o comando
     * seguinte procura o iframe da arvore antes de ele existir.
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
     * Sem fechar, o proximo comando do Selenium falha com "unexpected alert open".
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

    // ------------------------------------------------------------------
    // Testes
    // ------------------------------------------------------------------

    /**
     * Catalogo: o texto cadastrado para cada tarefa da issue, nos dois orgaos.
     *
     * Roda antes do ciclo de proposito. O instalador so cadastra tarefa nova,
     * entao base atualizada de versao anterior mantem o texto antigo - e o
     * ciclo falharia depois, sem dizer que a causa e o cadastro.
     */
    public function test_catalogo_de_andamentos_com_texto_exato()
    {
        foreach (array(CONTEXTO_ORGAO_A, CONTEXTO_ORGAO_B) as $strContexto) {
            $objBanco = new DatabaseUtils($strContexto);

            foreach ($this->catalogoDaIssue() as $strIdTarefaModulo => $strTextoEsperado) {
                $arrLinhas = $objBanco->query(
                    'select nome from tarefa where id_tarefa_modulo = ?',
                    array($strIdTarefaModulo)
                );

                $this->assertNotEmpty(
                    $arrLinhas,
                    'A tarefa ' . $strIdTarefaModulo . ' nao esta cadastrada em ' . $strContexto
                        . '. O modulo nao foi instalado ou atualizado nesta base.'
                );

                $strTextoAtual = $this->normalizar((string) $arrLinhas[0]['NOME']);
                $strEsperado = $this->normalizar($strTextoEsperado);

                $this->assertEquals(
                    $strEsperado,
                    $strTextoAtual,
                    'Texto cadastrado para ' . $strIdTarefaModulo . ' em ' . $strContexto
                        . ' diferente do previsto na issue.'
                        . $this->diagnosticarAcentuacao($strTextoAtual, $strEsperado)
                );
            }
        }
    }

    /**
     * Etapa 1: envio aberto. ORG1 registra o envio, ORG2 o recebimento.
     */
    #[Depends('test_catalogo_de_andamentos_com_texto_exato')]
    public function test_envio_aberto_registra_andamentos_nos_dois_orgaos()
    {
        putenv('DATABASE_HOST=org1-database');

        self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_A);
        self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_B);

        // Destino: mapeamento SEM a flag - estado real de campo.
        $this->entrarComo(self::$destinatario);
        $this->configurarMapeamento(self::$remetente, CONTEXTO_ORGAO_B, false);

        // Origem: mapeamento COM a flag - so ela origina.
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

        $this->aguardarAndamento(CONTEXTO_ORGAO_A, 'PEN_ENVIO_MULTIPLOS_ORGAOS');
        $this->aguardarAndamento(CONTEXTO_ORGAO_B, 'PEN_RECEBIMENTO_MULTIPLOS_ORGAOS');

        $this->assertAndamentosNoHistorico(
            self::$remetente,
            CONTEXTO_ORGAO_A,
            array('PEN_ENVIO_MULTIPLOS_ORGAOS')
        );
        $this->assertAndamentosNoHistorico(
            self::$destinatario,
            CONTEXTO_ORGAO_B,
            array('PEN_RECEBIMENTO_MULTIPLOS_ORGAOS')
        );
    }

    /**
     * Etapas 2, 3 e 4: pedido manual no destino, recebimento do pedido na
     * origem e conclusao com sucesso.
     *
     * O andamento de sucesso cobrado aqui e
     * PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_SUCESSO, o unico que o codigo grava
     * (SincronizacaoExpedirProcedimentoRN::531). Ver o cabecalho da classe
     * sobre PEN_SINC_MULTIPLOS_ORGAOS_SUCESSO.
     *
     * PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS NAO entra aqui: ele e do DESTINO
     * devolvendo pela tela de envio (pen_procedimento_expedir.php:447), nao da
     * origem atendendo o pedido manual - ver tarefasDeEnvioAutomatico().
     */
    #[Depends('test_envio_aberto_registra_andamentos_nos_dois_orgaos')]
    public function test_pedido_sincronizacao_manual_registra_andamentos()
    {
        // Arquivo diferente do anterior de proposito: conteudo repetido cai na
        // ACH-03 e a sincronizacao falharia por motivo alheio a este cenario.
        $this->incluirDocumentoExterno(self::$remetente, 'org1-database', 'arquivo_pequeno_B.pdf');

        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);
        $this->assertTrue(
            $this->paginaProcesso->validarBotaoExiste('Sincronizar Processo'),
            'Pre-condicao: o botao Sincronizar Processo deveria estar disponivel no destino.'
        );
        $this->solicitarSincronizacaoEConfirmar();

        // Etapa 2, no destino que pediu.
        $this->aguardarAndamento(CONTEXTO_ORGAO_B, 'PEN_PEDIDO_SINC_MANUAL_MULTIPLOS_ORGAOS');
        $this->assertAndamentosNoHistorico(
            self::$destinatario,
            CONTEXTO_ORGAO_B,
            array('PEN_PEDIDO_SINC_MANUAL_MULTIPLOS_ORGAOS')
        );

        // Etapas 3 e 4, na origem que atende o pedido.
        putenv('DATABASE_HOST=org1-database');
        $this->aguardarAndamento(CONTEXTO_ORGAO_A, 'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_RECEBIDO');
        $this->aguardarAndamento(CONTEXTO_ORGAO_A, 'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_SUCESSO');

        $this->assertAndamentosNoHistorico(
            self::$remetente,
            CONTEXTO_ORGAO_A,
            array(
                'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_RECEBIDO',
                'PEN_PEDIDO_SINC_MULTIPLOS_ORGAOS_SUCESSO',
            )
        );

        // O destino registra o atendimento do seu pedido: ao receber o reenvio,
        // adicionarAtividadeTramiteMultiplosOrgao conclui o PEDIDO_SINC_MANUAL e
        // grava PEDIDO_ENVIO.
        $this->aguardarAndamento(CONTEXTO_ORGAO_B, 'PEN_PEDIDO_ENVIO_MULTIPLOS_ORGAOS');
        $this->assertAndamentosNoHistorico(
            self::$destinatario,
            CONTEXTO_ORGAO_B,
            array('PEN_PEDIDO_ENVIO_MULTIPLOS_ORGAOS')
        );

        // O documento incluido na origem precisa ter chegado: sem isso a
        // sincronizacao registrou sucesso sem ter sincronizado nada.
        $this->assertGreaterThanOrEqual(
            2,
            $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_B),
            'A sincronizacao registrou sucesso, mas o documento incluido na origem nao chegou ao destino.'
        );
    }

    /**
     * Etapa 5: devolucao e cadeia de envio automatico.
     */
    #[Depends('test_pedido_sincronizacao_manual_registra_andamentos')]
    public function test_devolucao_automatica_registra_andamentos()
    {
        $this->incluirDocumentoExterno(self::$destinatario, 'org2-database', 'arquivo_pequeno_C.pdf');

        // Linha de base ANTES da devolucao - ver aguardarNovoAndamento().
        $arrBaseline = $this->contarAndamentosPorTarefa(
            CONTEXTO_ORGAO_B,
            $this->tarefasDeEnvioAutomatico()
        );

        $this->entrarComo(self::$destinatario);
        $this->abrirProcessoEAguardarArvore(self::$processoTeste['PROTOCOLO']);

        // Tela de devolucao em modo multiplos orgaos: destino fixo.
        $this->tramitarProcessoExternamenteMultiplosOrgaoDestinatario(true);

        $arrNovos = $this->aguardarNovoAndamento(CONTEXTO_ORGAO_B, $arrBaseline);
        $this->assertAndamentosNoHistorico(self::$destinatario, CONTEXTO_ORGAO_B, $arrNovos);

        // Na origem, a devolucao chega e o documento do destino aparece.
        putenv('DATABASE_HOST=org1-database');
        $this->processarPendenciasAte(function () {
            return $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_A) >= 3;
        });

        $this->assertGreaterThanOrEqual(
            3,
            $this->contarDocumentosNoBanco(CONTEXTO_ORGAO_A),
            'O documento incluido pelo destino nao chegou a origem apos a devolucao.'
                . $this->descreverAndamentos()
        );
    }

    /**
     * Fecho da issue: no historico dos DOIS orgaos, TODO andamento de multiplos
     * orgaos do processo aparece com o texto exato - nenhum atributo pendente,
     * nenhuma acentuacao quebrada.
     *
     * Esta e a rede: os testes anteriores cobram as tarefas de cada etapa;
     * aqui entra qualquer andamento que o ciclo tenha produzido alem delas.
     */
    #[Depends('test_devolucao_automatica_registra_andamentos')]
    public function test_historico_dos_dois_orgaos_com_texto_exato()
    {
        $arrOrgaos = array(
            array(self::$remetente, CONTEXTO_ORGAO_A),
            array(self::$destinatario, CONTEXTO_ORGAO_B),
        );

        foreach ($arrOrgaos as $arrOrgao) {
            list($arrDadosOrgao, $strContexto) = $arrOrgao;

            $strHistorico = $this->lerHistorico($arrDadosOrgao);
            $arrAndamentos = $this->listarAndamentosMultiplosOrgaos($strContexto);

            $this->assertNotEmpty(
                $arrAndamentos,
                'O processo nao tem nenhum andamento de multiplos orgaos em ' . $strContexto . '.'
                    . $this->descreverAndamentos()
            );

            foreach ($arrAndamentos as $arrAndamento) {
                $this->assertTextoNoHistorico(
                    $strHistorico,
                    $arrAndamento['TEXTO'],
                    $arrAndamento['MODULO'],
                    $strContexto
                );
            }
        }
    }

    /**
     * Conta os documentos do processo direto no banco do orgao informado.
     * Serve como condicao de espera: contar pela tela gastaria o
     * PEN_WAIT_TIMEOUT inteiro enquanto o processo nao chegou.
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
     * Deixa o ambiente neutro: a flag sobrevive a classe e faz os testes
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
