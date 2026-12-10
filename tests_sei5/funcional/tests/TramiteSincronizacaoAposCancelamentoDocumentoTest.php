<?php

use PHPUnit\Framework\Attributes\{Depends, Group};

/**
 * Issue #1228 - documento novo incluido pelo destino nao chegava na origem
 * quando um documento externo anterior havia sido cancelado na origem.
 *
 * Cenario, no ambito da funcionalidade de envio parcial / multiplos orgaos:
 *
 *   1. ORG1 cria processo com documento externo e tramita para ORG2;
 *   2. ORG1 cancela esse documento;
 *   3. ORG2 inclui um novo documento externo e devolve o processo para ORG1;
 *   4. ORG1 deve enxergar os DOIS documentos: o cancelado e o novo.
 *
 * Antes da correcao o passo 4 nao acontecia - o novo documento nao aparecia na
 * arvore do ORG1.
 *
 * Base: teste escrito na branch fix/1228-sincronizacao-anexo-cancelado, com tres
 * ajustes necessarios para que ele efetivamente executasse:
 *
 *   a) o #[Depends('CenarioBaseTestCase::setUpBeforeClass')] era atributo PHP
 *      real e fazia o PHPUnit abortar a classe inteira ("depends on ... which
 *      does not exist"); nos demais testes da suite ele aparece como comentario;
 *   b) a devolucao usava tramitarProcessoExternamente(), que tenta escolher
 *      repositorio e unidade - mas a tela de devolucao no modo multiplos orgaos
 *      tem o destino fixo, e o Selenium falhava com "Element is not currently
 *      interactable". O correto e tramitarProcessoExternamenteMultiplosOrgaoDestinatario();
 *   c) a pre-condicao (Mapeamento de Envio Parcial habilitado nos dois orgaos)
 *      nao era montada pelo teste, que so passava se o ambiente ja estivesse
 *      configurado por outro teste executado antes.
 *
 * Execution Groups
 * #[Group('execute_alone_group7')]
 */
class TramiteSincronizacaoAposCancelamentoDocumentoTest extends FixtureCenarioBaseTestCase
{
    public static $remetente;
    public static $destinatario;
    public static $processoTeste;
    public static $documentoCancelado;
    public static $documentoIncluidoNoDestino;

    /**
     * Habilita o Mapeamento de Envio Parcial para multiplos orgaos no orgao
     * logado, apontando para a unidade da contraparte.
     */
    /**
     * Cria o Mapeamento de Envio Parcial para a contraparte.
     *
     * $bolAtivarMultiplosOrgaos so vale para quem ORIGINA o envio com processo
     * aberto. O DESTINATARIO nao precisa da flag para devolver: o array
     * EnvioMultiplosOrgaos lista as unidades que recebem, entao a unidade de
     * origem nunca esta nele. Ver pen_procedimento_expedir.php.
     */
    private function habilitarMultiplosOrgaos(array $arrContrapartida, string $strContexto, bool $bolAtivarMultiplosOrgaos = true): void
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
            array($bolAtivarMultiplosOrgaos ? 'S' : 'N', $arrContrapartida['ID_ESTRUTURA'])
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

    /**
     * #[Depends('CenarioBaseTestCase::setUpBeforeClass')]
     *
     * Mantido como comentario, seguindo a convencao dos demais testes da suite:
     * como atributo real o PHPUnit aborta com "depends on ... which does not
     * exist", porque setUpBeforeClass nao e um metodo de teste.
     */
    public function test_tramitar_processo_para_destino()
    {
        self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_A);
        self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_B);

        // Pre-condicao: multiplos orgaos habilitado dos dois lados.
        $this->encerrarSessoes();
        $this->acessarSistema(
            self::$destinatario['URL'],
            self::$destinatario['SIGLA_UNIDADE'],
            self::$destinatario['LOGIN'],
            self::$destinatario['SENHA']
        );
        $this->habilitarMultiplosOrgaos(self::$remetente, CONTEXTO_ORGAO_B, false);

        $this->encerrarSessoes();
        $this->acessarSistema(
            self::$remetente['URL'],
            self::$remetente['SIGLA_UNIDADE'],
            self::$remetente['LOGIN'],
            self::$remetente['SENHA']
        );
        $this->habilitarMultiplosOrgaos(self::$destinatario, CONTEXTO_ORGAO_A);

        self::$processoTeste = $this->gerarDadosProcessoTeste(self::$remetente);
        self::$documentoCancelado = $this->gerarDadosDocumentoExternoTeste(self::$remetente, 'arquivo_pequeno_A.pdf');

        $objProtocoloDTO = $this->cadastrarProcessoFixture(self::$processoTeste);
        $this->cadastrarDocumentoExternoFixture(self::$documentoCancelado, $objProtocoloDTO->getDblIdProtocolo());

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

        $this->assertNotEmpty(self::$processoTeste['PROTOCOLO']);
    }

    #[Depends('test_tramitar_processo_para_destino')]
    public function test_cancelar_documento_no_orgao_de_origem()
    {
        $this->encerrarSessoes();
        $this->acessarSistema(
            self::$remetente['URL'],
            self::$remetente['SIGLA_UNIDADE'],
            self::$remetente['LOGIN'],
            self::$remetente['SENHA']
        );
        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);
        $this->navegarParaCancelarDocumento(0);
        $this->paginaCancelarDocumento->cancelar('Cancelamento para sincronizacao');

        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);
        $this->assertCount(
            1,
            $this->paginaProcesso->listarDocumentos(),
            'A origem deveria continuar com o documento cancelado na arvore.'
        );
    }

    #[Depends('test_cancelar_documento_no_orgao_de_origem')]
    public function test_devolver_novo_documento_para_origem()
    {
        $arrRemetenteDevolucao = $this->definirContextoTeste(CONTEXTO_ORGAO_B);
        self::$documentoIncluidoNoDestino = $this->gerarDadosDocumentoExternoTeste($arrRemetenteDevolucao, 'arquivo_pequeno_B.pdf');

        putenv('DATABASE_HOST=org2-database');
        $objProtocoloDTO = $this->consultarProcessoFixture(
            self::$processoTeste['PROTOCOLO'],
            ProtocoloRN::$TP_PROCEDIMENTO
        );
        $this->cadastrarDocumentoExternoFixture(
            self::$documentoIncluidoNoDestino,
            $objProtocoloDTO->getDblIdProtocolo()
        );

        $this->encerrarSessoes();
        $this->acessarSistema(
            $arrRemetenteDevolucao['URL'],
            $arrRemetenteDevolucao['SIGLA_UNIDADE'],
            $arrRemetenteDevolucao['LOGIN'],
            $arrRemetenteDevolucao['SENHA']
        );
        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);

        // Tela de devolucao no modo multiplos orgaos: destino fixo, sem escolha
        // de repositorio/unidade.
        $this->tramitarProcessoExternamenteMultiplosOrgaoDestinatario(true);

        $this->assertNotEmpty(self::$documentoIncluidoNoDestino);
    }

    #[Depends('test_devolver_novo_documento_para_origem')]
    public function test_receber_novo_documento_sem_reativar_documento_cancelado()
    {
        putenv('DATABASE_HOST=org1-database');

        // A devolucao em modo multiplos orgaos e uma sequencia de dois tramites
        // (sincronizacao automatica + envio automatico), e cada um avanca alguns
        // status por ciclo de monitoramento. Uma unica execucao de pendencias nao
        // basta: sem esperar, a assercao final roda antes de o recebimento sequer
        // ser tentado, e o teste falharia por motivo errado.
        for ($i = 0; $i < 8; $i++) {
            $this->executarTramitarPendenciasSimples();
            sleep(3);
        }

        $this->encerrarSessoes();
        $this->acessarSistema(
            self::$remetente['URL'],
            self::$remetente['SIGLA_UNIDADE'],
            self::$remetente['LOGIN'],
            self::$remetente['SENHA']
        );
        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);

        $listaDocumentos = $this->paginaProcesso->listarDocumentos();

        $this->assertCount(
            2,
            $listaDocumentos,
            'ISSUE #1228: o documento incluido pelo destino nao chegou na origem apos o '
            . 'cancelamento do documento externo anterior.'
        );

        $this->validarDocumentoCancelado($listaDocumentos[0]);
    }

    /*
     * ORG1 envia um documento a ORG2, cancela-o; ORG2 devolve o processo com
     * um novo documento do mesmo arquivo, que deve ser recebido na origem.
     */

    public function test_receber_documento_com_hash_igual_ao_cancelado()
    {

     /*
     * Sincroniza o anexo físico de um documento com o arquivo utilizado
     * na fixture de teste.
     *
     * Como o PHPUnit não executa dentro da sessão autenticada do SEI,
     * o registro do anexo é consultado diretamente no banco do órgão
     * correspondente.
     *
     * Além de substituir o conteúdo físico do anexo, atualiza seu tamanho
     * e hash MD5 no banco, garantindo a consistência entre o arquivo
     * armazenado e seus metadados.
     *
     * Retorna o tamanho e o hash SHA-256 do conteúdo para permitir a
     * comparação entre os documentos criados nos dois órgãos.
     */

        $sincronizarAnexoComArquivo = function (
            $objDocumentoDTO,
            string $strArquivo,
            string $strContextoBanco
        ) {
            $strArquivo = realpath($strArquivo);
            $this->assertNotFalse($strArquivo, 'Arquivo PDF de teste nao encontrado.');

            $numTamanhoArquivo = filesize($strArquivo);
            $this->assertNotFalse($numTamanhoArquivo, 'Nao foi possivel obter o tamanho do arquivo PDF.');

            $fpArquivo = fopen($strArquivo, 'rb');
            $this->assertNotFalse($fpArquivo, 'Nao foi possivel abrir o arquivo PDF para leitura.');
            try {
                $strConteudoArquivo = fread($fpArquivo, $numTamanhoArquivo);
            } finally {
                fclose($fpArquivo);
            }
            $this->assertNotFalse($strConteudoArquivo, 'Nao foi possivel ler o conteudo do arquivo PDF.');

           // O PHPUnit não executa dentro da sessão autenticada do SEI.
           // Por isso, consulta o registro do anexo diretamente no banco
           // do órgão correspondente.
    
            $objBanco = new DatabaseUtils($strContextoBanco);
            $arrAnexos = $objBanco->query(
                'select id_anexo, dth_inclusao from anexo where id_protocolo = ?',
                array($objDocumentoDTO->getDblIdDocumento())
            );
            $this->assertCount(1, $arrAnexos, 'O documento deveria possuir exatamente um anexo.');

            $mixDthInclusao = $arrAnexos[0]['DTH_INCLUSAO'];
            $this->assertNotEmpty($mixDthInclusao, 'O anexo deveria possuir data de inclusao.');
            if ($mixDthInclusao instanceof DateTimeInterface) {
                $strDthInclusao = $mixDthInclusao->format('d/m/Y H:i:s');
            } else {
                $strDthInclusao = null;
                foreach (['Y-m-d H:i:s', 'Y-m-d H:i:s.u', 'd/m/Y H:i:s', 'd/m/Y H:i:s.u'] as $strFormato) {
                    $objDthInclusao = DateTime::createFromFormat($strFormato, $mixDthInclusao);
                    $arrErrosData = DateTime::getLastErrors();
                    if (
                        $objDthInclusao !== false
                        && ($arrErrosData === false || (
                            empty($arrErrosData['warning_count'])
                            && empty($arrErrosData['error_count'])
                        ))
                    ) {
                        $strDthInclusao = $objDthInclusao->format('d/m/Y H:i:s');
                        break;
                    }
                }
                $this->assertNotNull(
                    $strDthInclusao,
                    'Formato de data de inclusao do anexo nao reconhecido.'
                );
            }

            $objAnexoDTO = new AnexoDTO();
            $objAnexoDTO->setNumIdAnexo($arrAnexos[0]['ID_ANEXO']);
            $objAnexoDTO->setDthInclusao($strDthInclusao);
            $objAnexoRN = new AnexoRN();
            $strLocalizacaoAnexo = $objAnexoRN->obterLocalizacao($objAnexoDTO);
            $strDiretorioAnexo = dirname($strLocalizacaoAnexo);
            if (!is_dir($strDiretorioAnexo)) {
                $this->assertTrue(
                    mkdir($strDiretorioAnexo, 0755, true),
                    'Nao foi possivel criar o diretorio do repositorio de anexos.'
                );
            }
            $this->assertTrue(
                copy($strArquivo, $strLocalizacaoAnexo),
                'Nao foi possivel gravar os bytes do PDF no anexo do documento.'
            );
            clearstatcache(true, $strLocalizacaoAnexo);

            $numTamanhoArquivoFisico = filesize($strLocalizacaoAnexo);
            $strConteudoArquivoFisico = file_get_contents($strLocalizacaoAnexo);
            $this->assertSame($numTamanhoArquivo, $numTamanhoArquivoFisico);
            $this->assertNotFalse($strConteudoArquivoFisico);
            $this->assertSame($strConteudoArquivo, $strConteudoArquivoFisico);

            $strHashMd5ArquivoFisico = hash_file('md5', $strLocalizacaoAnexo);
            $this->assertNotFalse($strHashMd5ArquivoFisico);

           // Atualiza o tamanho e o hash MD5 do anexo no banco,
           // garantindo que seus metadados correspondam ao arquivo físico.

            $objAnexoAtualizacaoDTO = new AnexoDTO();
            $objAnexoAtualizacaoDTO->setNumIdAnexo($arrAnexos[0]['ID_ANEXO']);
            $objAnexoAtualizacaoDTO->setNumTamanho($numTamanhoArquivoFisico);
            $objAnexoAtualizacaoDTO->setStrHash($strHashMd5ArquivoFisico);
            $objAnexoBD = new AnexoBD(BancoSEI::getInstance());
            $objAnexoBD->alterar($objAnexoAtualizacaoDTO);

            // Consulta os metadados atualizados para confirmar que o tamanho
            // e o hash MD5 foram persistidos corretamente no banco.

            $arrMetadadosAnexo = $objBanco->query(
                'select tamanho, hash from anexo where id_anexo = ?',
                [$arrAnexos[0]['ID_ANEXO']]
            );
            $this->assertCount(1, $arrMetadadosAnexo);
            $this->assertSame($numTamanhoArquivoFisico, (int) $arrMetadadosAnexo[0]['TAMANHO']);
            $this->assertSame($strHashMd5ArquivoFisico, $arrMetadadosAnexo[0]['HASH']);

            // Retorna o tamanho e o hash SHA-256 do conteúdo do arquivo
            // para comparação com o documento criado no outro órgão.

            return [
                'TAMANHO' => $numTamanhoArquivoFisico,
                'HASH' => base64_encode(hash('sha256', $strConteudoArquivoFisico, true)),
            ];
        };
        
        // Configura os órgãos de origem (ORG1) e destino (ORG2) e habilita
        // a comunicação entre eles para permitir a tramitação do processo.

        putenv('DATABASE_HOST=org1-database');
        self::$remetente = $this->definirContextoTeste(CONTEXTO_ORGAO_A);
        self::$destinatario = $this->definirContextoTeste(CONTEXTO_ORGAO_B);

        $this->encerrarSessoes();
        $this->acessarSistema(
            self::$destinatario['URL'],
            self::$destinatario['SIGLA_UNIDADE'],
            self::$destinatario['LOGIN'],
            self::$destinatario['SENHA']
        );
        $this->habilitarMultiplosOrgaos(self::$remetente, CONTEXTO_ORGAO_B, false);

        $this->encerrarSessoes();
        $this->acessarSistema(
            self::$remetente['URL'],
            self::$remetente['SIGLA_UNIDADE'],
            self::$remetente['LOGIN'],
            self::$remetente['SENHA']
        );
        $this->habilitarMultiplosOrgaos(self::$destinatario, CONTEXTO_ORGAO_A);

        // Cria o processo e seu documento inicial em ORG1.
        // O arquivo utilizado será reaproveitado em ORG2 para garantir
        // que o novo documento tenha exatamente o mesmo conteúdo binário.

        self::$processoTeste = $this->gerarDadosProcessoTeste(self::$remetente);
        self::$documentoCancelado = $this->gerarDadosDocumentoExternoTeste(
            self::$remetente,
            'arquivo_pequeno_A.pdf'
        );

        $objProtocoloDTO = $this->cadastrarProcessoFixture(self::$processoTeste);
        $objDocumentoCanceladoDTO = $this->cadastrarDocumentoExternoFixture(
            self::$documentoCancelado,
            $objProtocoloDTO->getDblIdProtocolo()
        );
        $arrComponenteOriginal = $sincronizarAnexoComArquivo(
            $objDocumentoCanceladoDTO,
            self::$documentoCancelado['ARQUIVO'],
            CONTEXTO_ORGAO_A
        );

        // Tramita o processo de ORG1 para ORG2, iniciando o fluxo de
        // recebimento do processo pelo órgão destinatário.

        $this->encerrarSessoes();
        $this->acessarSistema(
            self::$remetente['URL'],
            self::$remetente['SIGLA_UNIDADE'],
            self::$remetente['LOGIN'],
            self::$remetente['SENHA']
        );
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

       // Cancela o documento original em ORG1.
       // Esse documento deverá permanecer cancelado após a devolução
       // do processo por ORG2, mesmo que seja recebido outro documento
       // com o mesmo conteúdo.

        $this->encerrarSessoes();
        $this->acessarSistema(
            self::$remetente['URL'],
            self::$remetente['SIGLA_UNIDADE'],
            self::$remetente['LOGIN'],
            self::$remetente['SENHA']
        );
        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);
        $this->navegarParaCancelarDocumento(0);
        $this->paginaCancelarDocumento->cancelar('Cancelamento para sincronizacao');

        // Confirma que o documento original permanece no processo
        // e está efetivamente cancelado.

        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);
        $listaDocumentos = $this->paginaProcesso->listarDocumentos();
        $this->assertCount(1, $listaDocumentos);
        $this->validarDocumentoCancelado($listaDocumentos[0]);

        // Cria um novo documento em ORG2 utilizando o mesmo arquivo PDF do documento cancelado em ORG1.
        // O objetivo é simular o recebimento de um documento distinto,
        // mas com conteúdo idêntico ao de um documento já existente e cancelado.

        $arrRemetenteDevolucao = self::$destinatario;
        self::$documentoIncluidoNoDestino = $this->gerarDadosDocumentoExternoTeste(
            $arrRemetenteDevolucao,
            'arquivo_pequeno_A.pdf'
        );

        $this->encerrarSessoes();
        $this->acessarSistema(
            $arrRemetenteDevolucao['URL'],
            $arrRemetenteDevolucao['SIGLA_UNIDADE'],
            $arrRemetenteDevolucao['LOGIN'],
            $arrRemetenteDevolucao['SENHA']
        );
        putenv('DATABASE_HOST=org2-database');
        $objProtocoloDTO = $this->consultarProcessoFixture(
            self::$processoTeste['PROTOCOLO'],
            ProtocoloRN::$TP_PROCEDIMENTO
        );
        $objDocumentoIncluidoNoDestinoDTO = $this->cadastrarDocumentoExternoFixture(
            self::$documentoIncluidoNoDestino,
            $objProtocoloDTO->getDblIdProtocolo()
        );
        $arrComponenteIncluido = $sincronizarAnexoComArquivo(
            $objDocumentoIncluidoNoDestinoDTO,
            self::$documentoIncluidoNoDestino['ARQUIVO'],
            CONTEXTO_ORGAO_B
        );

        // Garante que o documento criado em ORG2 possui exatamente o mesmo
        // tamanho e conteúdo binário do documento original de ORG1.
        // Essa condição é essencial para reproduzir o cenário de recebimento
        // de um documento com hash igual ao de outro documento cancelado.

        $this->assertSame(
            $arrComponenteOriginal['TAMANHO'],
            $arrComponenteIncluido['TAMANHO'],
            'Os dois documentos devem usar arquivos com o mesmo tamanho.'
        );
        $this->assertSame(
            $arrComponenteOriginal['HASH'],
            $arrComponenteIncluido['HASH'],
            'Os dois documentos devem usar arquivos com o mesmo hash SHA-256.'
        );

        $this->encerrarSessoes();
        $this->acessarSistema(
            $arrRemetenteDevolucao['URL'],
            $arrRemetenteDevolucao['SIGLA_UNIDADE'],
            $arrRemetenteDevolucao['LOGIN'],
            $arrRemetenteDevolucao['SENHA']
        );
        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);
        $this->tramitarProcessoExternamenteMultiplosOrgaoDestinatario(true);

        // Processa as tramitações pendentes em ORG1 para aguardar a conclusão
        // da devolução do processo e a sincronização dos documentos recebidos.

        putenv('DATABASE_HOST=org1-database');
        for ($i = 0; $i < 8; $i++) {
            $this->executarTramitarPendenciasSimples();
            sleep(3);
        }

        $this->encerrarSessoes();
        $this->acessarSistema(
            self::$remetente['URL'],
            self::$remetente['SIGLA_UNIDADE'],
            self::$remetente['LOGIN'],
            self::$remetente['SENHA']
        );
        $this->abrirProcesso(self::$processoTeste['PROTOCOLO']);

        // Após receber a devolução, ORG1 deve possuir os dois documentos:
        // - Documento de ordem 1: original, que deve continuar cancelado.
        // - Documento de ordem 2: novo documento recebido de ORG2, que deve
        //   permanecer ativo, mesmo possuindo o mesmo hash do documento original.
        
        // Verifica se os dois documentos estão presentes
        $listaDocumentos = $this->paginaProcesso->listarDocumentos();
        $this->assertCount(
            2,
            $listaDocumentos,
            'ORG1 deve conter os documentos de ordem 1 e 2 apos receber a devolucao.'
        );

        // Verifica se o documento original continua cancelado
        $this->validarDocumentoCancelado($listaDocumentos[0]);

        // Verifica se o novo documento está presente
        $this->assertNotEmpty(
            $listaDocumentos[1],
            'O documento de ordem 2 enviado por ORG2 nao esta presente em ORG1.'
        );

        // Verifica se o novo documento não está cancelado
        $this->assertFalse(
            $this->paginaProcesso->ehDocumentoCancelado($listaDocumentos[1]),
            'O documento de ordem 2 recebido de ORG2 nao deve estar cancelado.'
        );
    }

    /**
     * Deixa o ambiente neutro para os demais testes da suite.
     *
     * Sem isso, o Mapeamento de Envio Parcial habilitado para multiplos orgaos
     * sobrevive a esta classe e faz os testes seguintes tramitarem em modo
     * "processo aberto e sincronizado" sem pedir - o processo nao fica bloqueado
     * na origem e cenarios classicos passam a falhar por timeout.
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
