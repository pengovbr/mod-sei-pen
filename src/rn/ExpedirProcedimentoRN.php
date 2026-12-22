<?php

use TRF4\UI\Renderer\Infra;

require_once DIR_SEI_WEB.'/SEI.php';

class ExpedirProcedimentoRN extends InfraRN
{
    /** Limite de tamanho do campo identificacao.complemento aceito pelo barramento. */
    const TAMANHO_MAXIMO_COMPLEMENTO = 100;


    const STA_SIGILO_PUBLICO = '1';
    const STA_SIGILO_RESTRITO = '2';
    const STA_SIGILO_SIGILOSO = '3';

    const STA_TIPO_PESSOA_FISICA = 'fisica';
    const STA_TIPO_PESSOA_JURIDICA = 'juridica';
    const STA_TIPO_PESSOA_ORGAOPUBLICO = 'orgaopublico';

    const ALGORITMO_HASH_DOCUMENTO = 'SHA256';
    const ALGORITMO_HASH_ASSINATURA = 'SHA256withRSA';

    const REGEX_ARQUIVO_TEXTO = '/^application\/|^text\//';
    const REGEX_ARQUIVO_IMAGEM = '/^image\//';
    const REGEX_ARQUIVO_AUDIO = '/^audio\//';
    const REGEX_ARQUIVO_VIDEO = '/^video\//';

    const TC_TIPO_CONTEUDO_TEXTO = 'txt';
    const TC_TIPO_CONTEUDO_IMAGEM = 'img';
    const TC_TIPO_CONTEUDO_AUDIO = 'aud';
    const TC_TIPO_CONTEUDO_VIDEO = 'vid';
    const TC_TIPO_CONTEUDO_OUTROS = 'out';

    //TODO: Alterar codificao do SEI para reconhecer esse novo estado do processo
    //Esse estado ser utilizado juntamente com os estados da expedio
    const TE_PROCEDIMENTO_BLOQUEADO = '4';
    const TE_PROCEDIMENTO_EM_PROCESSAMENTO = '5';

    //Verso com mudana na API relacionada  obrigatoriedade do carimbo de publicao
    const VERSAO_CARIMBO_PUBLICACAO_OBRIGATORIO = '3.0.7';

    protected $objProcessoEletronicoRN;
    protected $objParticipanteRN;
    protected $objProcedimentoRN;
    protected $objProtocoloRN;
    protected $objDocumentoRN;
    protected $objAtividadeRN;
    protected $objUsuarioRN;
    protected $objUnidadeRN;
    protected $objOrgaoRN;
    protected $objSerieRN;
    protected $objAnexoRN;
    protected $objPenParametroRN;
    protected $objPenRelTipoDocMapEnviadoRN;
    protected $objAssinaturaRN;
    protected $barraProgresso;
    protected $objProcedimentoAndamentoRN;
    protected $fnEventoEnvioMetadados;
    protected $objPenDebug;
    protected $objCacheMetadadosProtocolo=[];
    protected $arrCacheHierarquiaEstruturas=[];

    protected $arrPenMimeTypes = ["application/pdf", "application/vnd.oasis.opendocument.text", "application/vnd.oasis.opendocument.formula", "application/vnd.oasis.opendocument.spreadsheet", "application/vnd.oasis.opendocument.presentation", "text/xml", "text/rtf", "text/html", "text/plain", "text/csv", "image/gif", "image/jpeg", "image/png", "image/svg+xml", "image/tiff", "image/bmp", "audio/mp4", "audio/midi", "audio/ogg", "audio/vnd.wave", "video/avi", "video/mpeg", "video/mp4", "video/ogg", "video/webm"];


    protected $contadorDaBarraDeProgresso;

  public function __construct()
    {
      parent::__construct();

      //TODO: Remover criao de objetos de negcio no construtor da classe para evitar problemas de performance desnecessrios
      $this->objProcessoEletronicoRN = new ProcessoEletronicoRN();
      $this->objParticipanteRN = new ParticipanteRN();
      $this->objProcedimentoRN = new ProcedimentoRN();
      $this->objProtocoloRN = new ProtocoloRN();
      $this->objDocumentoRN = new DocumentoRN();
      $this->objAtividadeRN = new AtividadeRN();
      $this->objUsuarioRN = new UsuarioRN();
      $this->objUnidadeRN = new UnidadeRN();
      $this->objOrgaoRN = new OrgaoRN();
      $this->objSerieRN = new SerieRN();
      $this->objAnexoRN = new AnexoRN();
      $this->objPenParametroRN = new PenParametroRN();
      $this->objPenRelTipoDocMapEnviadoRN = new PenRelTipoDocMapEnviadoRN();
      $this->objAssinaturaRN = new AssinaturaRN();
      $this->objProcedimentoAndamentoRN = new ProcedimentoAndamentoRN();
      $this->objPenDebug = DebugPen::getInstance("PROCESSAMENTO");

      $this->barraProgresso = new InfraBarraProgresso();
      $this->barraProgresso->setNumMin(0);
  }

  protected function inicializarObjInfraIBanco()
    {
      return BancoSEI::getInstance();
  }

  protected function gravarLogDebug($parStrMensagem, $parNumIdentacao = 0, $parBolLogTempoProcessamento = true)
    {
      $this->objPenDebug->gravar($parStrMensagem, $parNumIdentacao, $parBolLogTempoProcessamento);
  }
  
  // TODO: Diminuir complexidade deste método, extraindo parte de sua lógica para métodos auxiliares
  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded  
  protected function expedirProcedimentoControlado(ExpedirProcedimentoDTO $objExpedirProcedimentoDTO)
    {
      $numIdTramite = 0;
    try {
        //Valida Permissão
        SessaoSEI::getInstance()->validarAuditarPermissao('pen_procedimento_expedir', __METHOD__, $objExpedirProcedimentoDTO);
        $dblIdProcedimento = $objExpedirProcedimentoDTO->getDblIdProcedimento();

        $objPenBlocoProcessoRN = new PenBlocoProcessoRN();
        $bolSinProcessamentoEmBloco = $objExpedirProcedimentoDTO->getBolSinProcessamentoEmBloco();
        $numIdBloco = $objExpedirProcedimentoDTO->getNumIdBloco();
        $numIdAtividade = $objExpedirProcedimentoDTO->getNumIdAtividade();
        $numIdUnidade = $objExpedirProcedimentoDTO->getNumIdUnidade();

      if(!$bolSinProcessamentoEmBloco) {
        $this->barraProgresso->exibir();
        $this->barraProgresso->setStrRotulo(ProcessoEletronicoINT::TEE_EXPEDICAO_ETAPA_VALIDACAO);
      }else{
          $this->gravarLogDebug("Processando envio de processo [expedirProcedimento] com Procedimento $dblIdProcedimento", 0, true);
          $numTempoInicialRecebimento = microtime(true);

          $this->gravarLogDebug(ProcessoEletronicoINT::TEE_EXPEDICAO_ETAPA_VALIDACAO, 2);
          $objPenBlocoProcessoDTO = new PenBlocoProcessoDTO();
          $objPenBlocoProcessoDTO->setDblIdProtocolo($dblIdProcedimento);
          $objPenBlocoProcessoDTO->setNumIdBlocoProcesso($numIdBloco);
          $objPenBlocoProcessoDTO->retTodos();

          $objPenBlocoProcessoRN = new PenBlocoProcessoRN();
          $objPenBlocoProcessoDTO = $objPenBlocoProcessoRN->consultar($objPenBlocoProcessoDTO);
      }

        $objInfraException = new InfraException();
        //Carregamento dos dados de processo e documento para validação e envio externo
        $objProcedimentoDTO = $this->consultarProcedimento($dblIdProcedimento);
        $objProcedimentoDTO->setArrObjDocumentoDTO($this->listarDocumentos($dblIdProcedimento));
        $objProcedimentoDTO->setArrObjParticipanteDTO($this->listarInteressados($dblIdProcedimento));
        $this->validarPreCondicoesExpedirProcedimento($objInfraException, $objProcedimentoDTO, null, $bolSinProcessamentoEmBloco);
        $this->validarParametrosExpedicao($objInfraException, $objExpedirProcedimentoDTO);
        $this->validarTramiteEmAndamento(
            $objInfraException,
            $objProcedimentoDTO,
            null,
            $objExpedirProcedimentoDTO->getNumIdUnidadeDestino(),
            $objExpedirProcedimentoDTO->getNumIdRepositorioDestino(),
            $objExpedirProcedimentoDTO->getBolSinMultiplosOrgaos()
        );
        $this->validarNaturezaTramiteExpedicao($objInfraException, $objProcedimentoDTO, $objExpedirProcedimentoDTO->getBolSinMultiplosOrgaos());

        //Apresentao da mensagens de validao na janela da barra de progresso
      if($objInfraException->contemValidacoes()) {
        if(!$bolSinProcessamentoEmBloco) {
            $this->barraProgresso->mover(0);
            $this->barraProgresso->setStrRotulo('Erro durante validação dos dados do processo.');
            $objInfraException->lancarValidacoes();
        }else{

            $arrErros = [];
          foreach($objInfraException->getArrObjInfraValidacao() as $objInfraValidacao) {
              $strAtributo = $objInfraValidacao->getStrAtributo();
            if(!array_key_exists($strAtributo, $arrErros)) {
              $arrErros[$strAtributo] = [];
            }
              $arrErros[$strAtributo][] = mb_convert_encoding($objInfraValidacao->getStrDescricao(), 'UTF-8', 'ISO-8859-1');
          }

            $this->gravarLogDebug(sprintf('Erro durante validação dos dados do processo %s.', $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado(), $arrErros), 2);
            LogSEI::getInstance()->gravar("Erro(s) observado(s) na validação do trâmite de bloco externo $numIdBloco: ".InfraException::inspecionar($objInfraException));
              
            $objPenBlocoProcessoRN->desbloquearProcessoBloco($dblIdProcedimento);
            return false;
        }
      }

        //Busca metadados do processo registrado em trâmite anterior
        $objMetadadosProcessoTramiteAnterior = $this->consultarMetadadosPEN($dblIdProcedimento);
        
        
        //Construção do cabeçalho para envio do processo
        //O mesmo NRE e usado em validarTramiteEmAndamento() para identificar o tramite cancelado automaticamente abaixo
        $strNumeroRegistro = $this->obterNumeroRegistroEnvio(
            $objProcedimentoDTO,
            $objExpedirProcedimentoDTO->getNumIdUnidadeDestino(),
            $objExpedirProcedimentoDTO->getBolSinMultiplosOrgaos()
        );

        $objCabecalho = $this->construirCabecalho($objExpedirProcedimentoDTO, $strNumeroRegistro, $dblIdProcedimento);

        //Construção do processo para envio
        $arrProcesso = $this->construirProcessoREST($dblIdProcedimento, $objExpedirProcedimentoDTO->getArrIdProcessoApensado(), $objMetadadosProcessoTramiteAnterior);

        //Obtém o tamanho total da barra de progreso
        $nrTamanhoTotalBarraProgresso = $this->obterTamanhoTotalDaBarraDeProgressoREST($arrProcesso);

      if(!$bolSinProcessamentoEmBloco) {
          //Atribui o tamanho máximo da barra de progresso
          $this->barraProgresso->setNumMax($nrTamanhoTotalBarraProgresso);

          //Exibe a barra de progresso após definir o seu tamanho
          $this->barraProgresso->mover(ProcessoEletronicoINT::NEE_EXPEDICAO_ETAPA_PROCEDIMENTO);
          $this->barraProgresso->setStrRotulo(sprintf(ProcessoEletronicoINT::TEE_EXPEDICAO_ETAPA_PROCEDIMENTO, $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado()));
      }else{
          $this->gravarLogDebug(sprintf(ProcessoEletronicoINT::TEE_EXPEDICAO_ETAPA_PROCEDIMENTO, $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado()), 2);
      }

        //Cancela envios interrompidos (situacao 1) deste processo para a mesma unidade de destino, de qualquer NRE
        $this->cancelarTramitesInterrompidos($objProcedimentoDTO, $strNumeroRegistro, $objExpedirProcedimentoDTO);

        $param = [
        'novoTramiteDeProcesso' => [
            'cabecalho' => $objCabecalho,
            'processo' => $arrProcesso
        ],
        'dblIdProcedimento' => $dblIdProcedimento
        ];

        $novoTramite = $this->objProcessoEletronicoRN->enviarProcessoREST($param);

        $numIdTramite = $novoTramite->IDT;
        $this->lancarEventoEnvioMetadados($numIdTramite);

        $this->atualizarPenProtocolo($dblIdProcedimento);

        if (isset($novoTramite)) {
            $objTramite = $novoTramite;
            $this->objProcedimentoAndamentoRN->setOpts($objTramite->NRE, $objTramite->IDT, ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_EXPEDIDO), $dblIdProcedimento);

          try {
              $this->objProcedimentoAndamentoRN->cadastrar(ProcedimentoAndamentoDTO::criarAndamento('Envio do metadados do processo', 'S'));

            if($bolSinProcessamentoEmBloco) {
              $this->gravarLogDebug(sprintf('Envio do metadados do processo %s', $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado()), 2);
              $objPenBlocoProcessoDTO->setNumIdAndamento(ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_INICIADO);
              $objPenBlocoProcessoRN->alterar($objPenBlocoProcessoDTO);
              $idAtividadeExpedicao = $numIdAtividade;
            }else{
                $idAtividadeExpedicao = $this->bloquearProcedimentoExpedicao($objExpedirProcedimentoDTO, $arrProcesso['idProcedimentoSEI']);
            }

              $this->objProcessoEletronicoRN->cadastrarTramiteDeProcesso(
                  $arrProcesso['idProcedimentoSEI'],
                  $objTramite->NRE,
                  $objTramite->IDT,
                  ProcessoEletronicoRN::$STA_TIPO_TRAMITE_ENVIO,
                  $objTramite->dataHoraDeRegistroDoTramite,
                  $objExpedirProcedimentoDTO->getNumIdRepositorioOrigem(),
                  $objExpedirProcedimentoDTO->getNumIdUnidadeOrigem(),
                  $objExpedirProcedimentoDTO->getNumIdRepositorioDestino(),
                  $objExpedirProcedimentoDTO->getNumIdUnidadeDestino(),
                  $arrProcesso,
                  $objTramite->ticketParaEnvioDeComponentesDigitais,
                  $objTramite->processosComComponentesDigitaisSolicitados,
                  $bolSinProcessamentoEmBloco,
                  $numIdUnidade
              );


                $this->objProcessoEletronicoRN->cadastrarTramitePendente($objTramite->IDT, $idAtividadeExpedicao);

                //TODO: Erro no BARRAMENTO: Processo no pode ser enviado se possuir 2 documentos iguais(mesmo hash)
                //TODO: Melhoria no barramento de servios. O mtodo solicitar metadados no deixa claro quais os componentes digitais que
                //precisam ser baixados. No cenrio de retorno de um processo existente, a nica forma  consultar o status do trâmite para
                //saber quais precisam ser baixados. O processo poderia ser mais otimizado se o retorno nos metadados j informasse quais os
                //componentes precisam ser baixados, semelhante ao que ocorre no enviarProcesso onde o barramento informa quais os componentes
                //que precisam ser enviados

                $this->enviarComponentesDigitais($objTramite->NRE, $objTramite->IDT, $arrProcesso['protocolo'], $bolSinProcessamentoEmBloco);

                //TODO: Ao enviar o processo e seus documentos, necessrio bloquear os documentos para alterao
                //pois eles j foram visualizados
                //$objDocumentoRN = new DocumentoRN();
                //$objDocumentoRN->bloquearConsultado($objDocumentoRN->consultarRN0005($objDocumentoDTO));

                //TODO: Implementar o registro de auditoria, armazenando os metadados xml enviados para o PEN

                //TODO: Alterar atualizao para somente apresentar ao final de todo o trâmite
                //$this->barraProgresso->mover(ProcessoEletronicoINT::NEE_EXPEDICAO_ETAPA_CONCLUSAO);

            if(!$bolSinProcessamentoEmBloco) {
              $this->barraProgresso->mover($this->barraProgresso->getNumMax());
              $this->barraProgresso->setStrRotulo(ProcessoEletronicoINT::TEE_EXPEDICAO_ETAPA_CONCLUSAO);
            }else{
              $this->gravarLogDebug('Concluído envio dos componentes do processo', 2);
              $objPenBlocoProcessoDTO->setNumIdAndamento(ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_COMPONENTES_ENVIADOS_REMETENTE);
              $objPenBlocoProcessoRN->alterar($objPenBlocoProcessoDTO);
            }

              $this->objProcedimentoAndamentoRN->cadastrar(ProcedimentoAndamentoDTO::criarAndamento('Concluído envio dos componentes do processo', 'S'));

              $this->receberReciboDeEnvio($objTramite->IDT);

            if ($objExpedirProcedimentoDTO->getBolSinMultiplosOrgaos()) {
                $this->desbloquearProcessoExpedicao($arrProcesso['idProcedimentoSEI']);
            }

              $this->gravarLogDebug(sprintf('Trâmite do processo %s foi concluído', $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado()), 2);

              // Gravar atividae de envio multiplos orgaos
            if ($objExpedirProcedimentoDTO->getBolSinMultiplosOrgaos()) {
              $this->objProcessoEletronicoRN->cadastrarAtividadePedidoSincronizacao($objProcedimentoDTO, ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_ENVIO_MULTIPLOS_ORGAOS);
            }

              $numTempoTotalRecebimento = round(microtime(true) - $numTempoInicialRecebimento, 2);
              $this->gravarLogDebug("Finalizado o envio de protocolo número " . $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado() . " (Tempo total: {$numTempoTotalRecebimento}s)", 0, true);
          }
          catch (\Exception $e) {
              //Realiza o desbloqueio do processo
            try{ $this->desbloquearProcessoExpedicao($arrProcesso['idProcedimentoSEI']); 
            } catch (Exception $ex) { 
            }

              //Realiza o cancelamento do tramite
            try{
              if($numIdTramite != 0) {
                  $this->objProcessoEletronicoRN->cancelarTramite($numIdTramite);
              }
            } catch (InfraException) { 
            }

              $this->registrarAndamentoExpedicaoAbortada($arrProcesso['idProcedimentoSEI']);

              $this->objProcedimentoAndamentoRN->cadastrar(ProcedimentoAndamentoDTO::criarAndamento('Concluído envio dos componentes do processo', 'N'));
              throw $e;
          }
        }

    } catch (\Exception $e) {
        $this->gravarLogDebug("Erro processando envio de processo: $e", 0, true);
      if($bolSinProcessamentoEmBloco) {
          $objPenBlocoProcessoRN->desbloquearProcessoBloco($dblIdProcedimento);
      } else {
          // Impedimentos identificados na validação do processo, como o trâmite anterior ainda em
          // andamento, possuem mensagem própria e não podem ser apresentados como falha de comunicação
        if($e instanceof InfraException && $e->contemValidacoes()) {
            throw $e;
        }

          throw new InfraException('Módulo do Tramita: Falha de comunicação com o serviços de integração. Por favor, tente novamente mais tarde.', $e);
      }
    }
  }

  /**
   * NREs que podem ser usados no cabecalho do envio externo do processo
   *
   * E o NRE do ultimo tramite recebido (ou dos metadados do tramite anterior). Sem ele, no envio de processo
   * aberto/sincronizado (multiplos orgaos), e o NRE do tramite ja concluido para a unidade de destino. Envio
   * sem NRE (processo nunca recebido) gera um NRE novo no Tramita GOV.BR.
   *
   * O tramite na situacao 1 (Iniciado) so e cancelado automaticamente antes do envio quando e o ultimo do NRE
   * usado no envio (ver necessitaCancelamentoTramiteAnterior), por isso a validacao de tramite em andamento usa
   * esta mesma regra.
   *
   * @param  ProcedimentoDTO $objProcedimentoDTO Processo a ser enviado
   * @param  int|null $numIdUnidadeDestino Unidade de destino do envio
   * @param  bool|null $bolSinMultiplosOrgaos Envio de processo aberto/sincronizado. Null quando ainda nao se sabe
   *                                         (tela de validacao): considera tambem o NRE do tramite concluido
   * @return array NREs possiveis do envio (vazio quando o envio gera um NRE novo)
   */
  protected function listarNumerosRegistroEnvio(ProcedimentoDTO $objProcedimentoDTO, $numIdUnidadeDestino = null, $bolSinMultiplosOrgaos = null)
  {
      $dblIdProcedimento = $objProcedimentoDTO->getDblIdProcedimento();
      $strNumeroRegistro = null;

      $objMetadadosProcessoTramiteAnterior = $this->consultarMetadadosPEN($dblIdProcedimento);
    if(!isset($objMetadadosProcessoTramiteAnterior->documento)) {
        $objProcessoEletronicoPesquisaDTO = new ProcessoEletronicoDTO();
        $objProcessoEletronicoPesquisaDTO->setDblIdProcedimento($dblIdProcedimento);
        $objUltimoTramiteRecebidoDTO = $this->objProcessoEletronicoRN->consultarUltimoTramiteRecebido($objProcessoEletronicoPesquisaDTO);
        $strNumeroRegistro = isset($objUltimoTramiteRecebidoDTO) ? $objUltimoTramiteRecebidoDTO->getStrNumeroRegistro() : $objMetadadosProcessoTramiteAnterior?->NRE;
    }

    if(!InfraString::isBolVazia($strNumeroRegistro)) {
        return [(string) $strNumeroRegistro];
    }

      // O reaproveitamento do NRE de um tramite ja CONCLUIDO so vale no modo
      // "processo aberto e sincronizado" (multiplos orgaos), onde preservar a
      // continuidade da conversa com o barramento e justamente o objetivo.
      //
      // Em envio externo comum ele quebra o reenvio: o barramento compara os
      // hashes declarados agora com os que gravou naquele NRE e, como os
      // documentos mudaram, recusa com
      // "0047 - hash de ao menos um componente digital nao confere".
      //
      // A release/4.1.0 nao possui este metodo, por isso nao sofre do problema.
      // Confirmado por teste: com o reuso irrestrito, CancelamentoTramiteIndividualTest
      // e TramiteRecebimentoDocumentoAvulsoTest falham; restringindo, passam.
    if($bolSinMultiplosOrgaos !== false && !InfraString::isBolVazia($numIdUnidadeDestino)) {
        $strNumeroRegistro = $this->buscarNRETramitadoAnteriormenteConcluido($objProcedimentoDTO, $numIdUnidadeDestino);
      if(!InfraString::isBolVazia($strNumeroRegistro)) {
        return [(string) $strNumeroRegistro];
      }
    }

      return [];
  }

  /**
   * NRE usado no cabecalho do envio externo do processo (null gera um NRE novo)
   *
   * @param  ProcedimentoDTO $objProcedimentoDTO Processo a ser enviado
   * @param  int|null $numIdUnidadeDestino Unidade de destino do envio
   * @param  bool $bolSinMultiplosOrgaos Envio de processo aberto/sincronizado
   * @return string|null
   */
  protected function obterNumeroRegistroEnvio(ProcedimentoDTO $objProcedimentoDTO, $numIdUnidadeDestino, $bolSinMultiplosOrgaos)
  {
      $arrNumeroRegistro = $this->listarNumerosRegistroEnvio($objProcedimentoDTO, $numIdUnidadeDestino, (bool) $bolSinMultiplosOrgaos);
      return empty($arrNumeroRegistro) ? null : $arrNumeroRegistro[0];
  }

  /**
   * Busca o NRE do processo que foi tramitado anteriormente e que se encontra com status concluído
   *
   * @param ProcedimentoDTO $objProcedimentoDTO
   * @param ExpedirProcedimentoDTO $objExpedirProcedimentoDTO
   * @return string|null
   */
  protected function buscarNRETramitadoAnteriormenteConcluido(ProcedimentoDTO $objProcedimentoDTO, $numIdUnidadeDestino): ?string
  {
      $strNumeroRegistro = null;

      $objTramiteDTO = new TramiteDTO();
      $objTramiteDTO->retTodos();
      $objTramiteDTO->setNumMaxRegistrosRetorno(1);
      $objTramiteDTO->setOrdNumIdTramite(InfraDTO::$TIPO_ORDENACAO_DESC);
      $objTramiteDTO->setNumIdProcedimento($objProcedimentoDTO->getDblIdProcedimento());
      $objTramiteDTO->setStrStaTipoProtocolo(
          [ProcessoEletronicoRN::$STA_TIPO_PROTOCOLO_PROCESSO, ProcessoEletronicoRN::$STA_TIPO_PROTOCOLO_DOCUMENTO_AVULSO],
          InfraDTO::$OPER_IN
      );
      
      $objTramiteBD = new TramiteBD($this->getObjInfraIBanco());
      $objTramiteDTO = $objTramiteBD->consultar($objTramiteDTO);
    if ($objTramiteDTO) {
      $arrTramite = $this->objProcessoEletronicoRN->consultarTramites(null, null, null, $numIdUnidadeDestino, $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado(), null, ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_RECIBO_RECEBIDO_REMETENTE, 1);
      if ($arrTramite && count($arrTramite) > 0) {
          $strNumeroRegistro = $arrTramite[0]->NRE;
      }
    }

      return $strNumeroRegistro;
  }

  protected function expedirSincronizarProcedimentoControlado(ExpedirProcedimentoDTO $objExpedirProcedimentoDTO)
    {
      $numIdTramite = 0;
      $numTempoInicialRecebimento = microtime(true);
    try {
        //Valida Permissão
        SessaoSEI::getInstance()->validarAuditarPermissao('pen_procedimento_expedir', __METHOD__, $objExpedirProcedimentoDTO);
        $dblIdProcedimento = $objExpedirProcedimentoDTO->getDblIdProcedimento();

        $objPenBlocoProcessoRN = new PenBlocoProcessoRN();
        $numIdAtividade = $objExpedirProcedimentoDTO->getNumIdAtividade();
        $numIdUnidade = $objExpedirProcedimentoDTO->getNumIdUnidade();

        $objInfraException = new InfraException();
        //Carregamento dos dados de processo e documento para validação e envio externo
        $objProcedimentoDTO = $this->consultarProcedimento($dblIdProcedimento);
        $objProcedimentoDTO->setArrObjDocumentoDTO($this->listarDocumentos($dblIdProcedimento));
        $objProcedimentoDTO->setArrObjParticipanteDTO($this->listarInteressados($dblIdProcedimento));

        //Busca metadados do processo registrado em trâmite anterior
        $objMetadadosProcessoTramiteAnterior = $objExpedirProcedimentoDTO->getObjMetadadosProcedimento();
        
        //Construção do cabeçalho para envio do processo
        $objProcessoEletronicoPesquisaDTO = new ProcessoEletronicoDTO();
        $objProcessoEletronicoPesquisaDTO->setDblIdProcedimento($dblIdProcedimento);
        $objUltimoTramiteRecebidoDTO = $this->objProcessoEletronicoRN->consultarUltimoTramiteRecebido($objProcessoEletronicoPesquisaDTO);

      if(isset($objMetadadosProcessoTramiteAnterior->documento)) {
          $strNumeroRegistro = null;
      }else{
          $strNumeroRegistro = isset($objUltimoTramiteRecebidoDTO) ? $objUltimoTramiteRecebidoDTO->getStrNumeroRegistro() : $objMetadadosProcessoTramiteAnterior?->NRE;
          $propriedadesAdicionais = isset($objMetadadosProcessoTramiteAnterior->propriedadesAdicionais)
              ? ($objMetadadosProcessoTramiteAnterior->propriedadesAdicionais ?: [])
              : [];
      }

        $objCabecalho = $this->construirCabecalho($objExpedirProcedimentoDTO, $strNumeroRegistro, $dblIdProcedimento);
        //Construção do processo para envio
        $arrProcesso = $this->construirProcessoREST($dblIdProcedimento, $objExpedirProcedimentoDTO->getArrIdProcessoApensado(), $objMetadadosProcessoTramiteAnterior);

        //Obtém o tamanho total da barra de progreso
        $nrTamanhoTotalBarraProgresso = $this->obterTamanhoTotalDaBarraDeProgressoREST($arrProcesso);

        //Exibe a barra de progresso após definir o seu tamanho
        // $this->barraProgresso->mover(ProcessoEletronicoINT::NEE_EXPEDICAO_ETAPA_PROCEDIMENTO);
        // $this->barraProgresso->setStrRotulo(sprintf(ProcessoEletronicoINT::TEE_EXPEDICAO_ETAPA_PROCEDIMENTO, $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado()));

        //Cancela trâmite anterior caso este esteja travado em status inconsistente 1 - STA_SITUACAO_TRAMITE_INICIADO
        $objTramitesAnteriores = $this->consultarTramitesAnteriores($strNumeroRegistro);
      if($objTramiteInconsistente = $this->necessitaCancelamentoTramiteAnterior($objTramitesAnteriores)) {
          $this->objProcessoEletronicoRN->cancelarTramite($objTramiteInconsistente->IDT);
      }

        $param = [
        'novoTramiteDeProcesso' => [
            'cabecalho' => $objCabecalho,
            'processo' => $arrProcesso
        ],
        'dblIdProcedimento' => $dblIdProcedimento
        ];

        $novoTramite = $this->objProcessoEletronicoRN->enviarProcessoREST($param);

        $numIdTramite = $novoTramite->IDT;
        $this->lancarEventoEnvioMetadados($numIdTramite);

        $this->atualizarPenProtocolo($dblIdProcedimento);

        if (isset($novoTramite)) {
            $objTramite = $novoTramite;
            $this->objProcedimentoAndamentoRN->setOpts($objTramite->NRE, $objTramite->IDT, ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_EXPEDIDO), $dblIdProcedimento);

          try {
              $this->objProcedimentoAndamentoRN->cadastrar(ProcedimentoAndamentoDTO::criarAndamento('Envio do metadados do processo', 'S'));

              $this->objProcessoEletronicoRN->cadastrarTramiteDeProcesso(
                  $arrProcesso['idProcedimentoSEI'],
                  $objTramite->NRE,
                  $objTramite->IDT,
                  ProcessoEletronicoRN::$STA_TIPO_TRAMITE_ENVIO,
                  $objTramite->dataHoraDeRegistroDoTramite,
                  $objExpedirProcedimentoDTO->getNumIdRepositorioOrigem(),
                  $objExpedirProcedimentoDTO->getNumIdUnidadeOrigem(),
                  $objExpedirProcedimentoDTO->getNumIdRepositorioDestino(),
                  $objExpedirProcedimentoDTO->getNumIdUnidadeDestino(),
                  $arrProcesso,
                  $objTramite->ticketParaEnvioDeComponentesDigitais,
                  $objTramite->processosComComponentesDigitaisSolicitados,
                  false,
                  $numIdUnidade
              );


              $this->objProcessoEletronicoRN->cadastrarTramitePendente($objTramite->IDT, $idAtividadeExpedicao);

              $this->enviarComponentesDigitais($objTramite->NRE, $objTramite->IDT, $arrProcesso['protocolo'], false);

              $this->objProcedimentoAndamentoRN->cadastrar(ProcedimentoAndamentoDTO::criarAndamento('Concluído envio dos componentes do processo', 'S'));

              $this->receberReciboDeEnvio($objTramite->IDT);

              $this->gravarLogDebug(sprintf('Trâmite do processo %s foi concluído', $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado()), 2);

              $numTempoTotalRecebimento = round(microtime(true) - $numTempoInicialRecebimento, 2);
              $this->gravarLogDebug("Finalizado o envio de protocolo número " . $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado() . " (Tempo total: {$numTempoTotalRecebimento}s)", 0, true);
          }
          catch (\Exception $e) {
              //Realiza o cancelamento do tramite
            try{
              if($numIdTramite != 0) {
                  $this->objProcessoEletronicoRN->cancelarTramite($numIdTramite);
              }
            } catch (InfraException) { 
            }

              $this->registrarAndamentoExpedicaoAbortada($arrProcesso['idProcedimentoSEI']);

              $this->objProcedimentoAndamentoRN->cadastrar(ProcedimentoAndamentoDTO::criarAndamento('Concluído envio dos componentes do processo', 'N'));
              throw $e;
          }
        }

    } catch (\Exception $e) {
        $this->gravarLogDebug("Erro processando envio de processo: $e", 0, true);
        throw new InfraException('Módulo do Tramita: Falha de comunicação com o serviços de integração. Por favor, tente novamente mais tarde.', $e);
    }
  }

    /**
     * Busca metadados do processo registrado no Barramento de Serviços do PEN em trâmites anteriores
     *
     * @return stdClass Metadados do Processo
     */
  protected function consultarMetadadosPEN($parDblIdProcedimento)
    {
      $objMetadadosProtocolo = null;
    if(array_key_exists($parDblIdProcedimento, $this->objCacheMetadadosProtocolo)) {
        $objMetadadosProtocolo = $this->objCacheMetadadosProtocolo[$parDblIdProcedimento];
    } else {
      try{
          $objTramiteDTO = new TramiteDTO();
          $objTramiteDTO->setNumIdProcedimento($parDblIdProcedimento);
          $objTramiteDTO->setStrStaTipoTramite(ProcessoEletronicoRN::$STA_TIPO_TRAMITE_RECEBIMENTO);
          $objTramiteDTO->setOrd('IdTramite', InfraDTO::$TIPO_ORDENACAO_DESC);
          $objTramiteDTO->setNumMaxRegistrosRetorno(1);
          $objTramiteDTO->retNumIdTramite();

          $objTramiteBD = new TramiteBD($this->getObjInfraIBanco());
          $objTramiteDTO = $objTramiteBD->consultar($objTramiteDTO);

        if(isset($objTramiteDTO)) {
          $parNumIdentificacaoTramite = $objTramiteDTO->getNumIdTramite();
          $objRetorno = $this->objProcessoEletronicoRN->solicitarMetadados($parNumIdentificacaoTramite);

          if(isset($objRetorno)) {
                $objMetadadosProtocolo = $objRetorno->metadados;
          }
        }
      }
      catch(Exception){
          //Em caso de falha na comunicação com o barramento neste ponto, o procedimento deve serguir em frente considerando
          //que os metadados do protocolo não pode ser obtida
          LogSEI::getInstance()->gravar("Falha na obtenção dos metadados de trâmites anteriores do processo ($parDblIdProcedimento) durante trâmite externo.", LogSEI::$AVISO);
      }
    }

      $this->objCacheMetadadosProtocolo[$parDblIdProcedimento] = $objMetadadosProtocolo;
      return $objMetadadosProtocolo;
  }

        /**
         * Método responsável por obter o tamanho total que terá a barra de progresso, considerando os diversos componentes digitais
         * a quantidade de partes em que cada um será particionado
         *
         * @author Josinaldo Júnior <josinaldo.junior@basis.com.br>
         * @param  $parObjProcesso
         * @return float|int $totalBarraProgresso
         */
  private function obterTamanhoTotalDaBarraDeProgressoREST($parObjProcesso)
    {

      $nrTamanhoMegasMaximo = ProcessoEletronicoRN::obterTamanhoBlocoTransferencia();
      $nrTamanhoBytesMaximo = ($nrTamanhoMegasMaximo * 1024 ** 2); //Qtd de MB definido como parametro

      $totalBarraProgresso = 2;
      $this->contadorDaBarraDeProgresso = 2;
      $arrHashIndexados = [];
    foreach ($parObjProcesso['documentos'] as $objDoc)
      {
        $arrComponentesDigitais = is_array($objDoc['componentesDigitais']) ? $objDoc['componentesDigitais'] : [$objDoc['componentesDigitais']];       
      foreach ($arrComponentesDigitais as $objComponenteDigital) {
        $strHashComponente = ProcessoEletronicoRN::getHashFromMetaDadosREST($objComponenteDigital['hash']);
        if(!in_array($strHashComponente, $arrHashIndexados)) {
            $arrHashIndexados[] = $strHashComponente;
            $nrTamanhoComponente = $objComponenteDigital['tamanhoEmBytes'];
          if($nrTamanhoComponente > $nrTamanhoBytesMaximo) {
            $qtdPartes = ceil($nrTamanhoComponente / $nrTamanhoBytesMaximo);
            $totalBarraProgresso += $qtdPartes;
            continue;
          }
            $totalBarraProgresso++;
        }
      }
    }

      return $totalBarraProgresso;
  }

  public function listarRepositoriosDeEstruturas()
    {
      $dadosArray = [];
      $arrObjRepositorioDTO = $this->objProcessoEletronicoRN->listarRepositoriosDeEstruturas();
    foreach ($arrObjRepositorioDTO as $repositorio) {
        $dadosArray[$repositorio->getNumId()] = $repositorio->getStrNome();
    }

      return $dadosArray;
  }

  public function consultarMotivosUrgencia()
    {
      return $this->objProcessoEletronicoRN->consultarMotivosUrgencia();
  }

  protected function construirCabecalho(ExpedirProcedimentoDTO $objExpedirProcedimentoDTO, $strNumeroRegistro, $dblIdProcedimento = null)
    {
    if(!isset($objExpedirProcedimentoDTO)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $objExpedirProcedimentoDTO não informado.');
    }

      // Atenção: Comportamento desativado até que seja tratado o recebimento de um processo recebendo um novo documento
      // com mesmo arquivo/hash de outro documento já existente no processo
      $bolObrigarEnvioDeTodosOsComponentesDigitais = !$this->enviarApenasComponentesDigitaisPendentes(
          $objExpedirProcedimentoDTO->getNumIdRepositorioDestino(),
          $objExpedirProcedimentoDTO->getNumIdUnidadeDestino()
      );

      $cabecalho = $this->objProcessoEletronicoRN->construirCabecalho(
          $strNumeroRegistro,
          $objExpedirProcedimentoDTO->getNumIdRepositorioOrigem(),
          $objExpedirProcedimentoDTO->getNumIdUnidadeOrigem(),
          $objExpedirProcedimentoDTO->getNumIdRepositorioDestino(),
          $objExpedirProcedimentoDTO->getNumIdUnidadeDestino(),
          $objExpedirProcedimentoDTO->getBolSinUrgente(),
          $objExpedirProcedimentoDTO->getNumIdMotivoUrgencia(),
          $bolObrigarEnvioDeTodosOsComponentesDigitais,
          $dblIdProcedimento,
          $objExpedirProcedimentoDTO->getBolSinMultiplosOrgaos() ?: false
      );

    if (!empty($dblIdProcedimento) && ($objExpedirProcedimentoDTO->getBolSinMultiplosOrgaos() ?: false)) {
        $objProcedimentoDTO = $this->consultarProcedimento($dblIdProcedimento);
        $cabecalho["propriedadesAdicionais"][] = [
            "chave" => "PEN_NIVEL_SIGILO_PROCESSO",
            "valor" => $this->obterNivelSigiloPEN($objProcedimentoDTO->getStrStaNivelAcessoLocalProtocolo())
        ];

        if ($objProcedimentoDTO->getStrStaNivelAcessoLocalProtocolo() == ProtocoloRN::$NA_RESTRITO) {
            $objPenRelHipoteseLegalRN = new PenRelHipoteseLegalEnvioRN();
            $cabecalho["propriedadesAdicionais"][] = [
                "chave" => "PEN_HIPOTESE_LEGAL_PROCESSO",
                "valor" => $objPenRelHipoteseLegalRN->getIdHipoteseLegalPEN($objProcedimentoDTO->getNumIdHipoteseLegalProtocolo())
            ];
        }
    }

    if (!empty($dblIdProcedimento)) {
        $objProcedimentoDTO = $this->consultarProcedimento($dblIdProcedimento);
      if (!empty($objProcedimentoDTO->getStrNomeTipoPrioridade())) {
          $cabecalho['propriedadesAdicionais'][] = [
              'chave' => 'PEN_NOME_PRIORIDADE_PROCESSO',
              'valor' => mb_convert_encoding($objProcedimentoDTO->getStrNomeTipoPrioridade(), 'UTF-8', 'ISO-8859-1')
          ];
      }
    }

      return $cabecalho;
  }

    /**
     * Verifica se a unidade tem mapeamento de apenas envio de componentes digitais pendentes
     *
     * @param  $numIdRepositorioDestino
     * @param  $numIdUnidadeDestino
     * @return bool
     */
  private function enviarApenasComponentesDigitaisPendentes($numIdRepositorioDestino, $numIdUnidadeDestino)
    {
      $objEnvioParcialDTO = new PenRestricaoEnvioComponentesDigitaisDTO();
      $objEnvioParcialDTO->retNumIdEstrutura();
      $objEnvioParcialDTO->retNumIdUnidadePen();
      $objEnvioParcialDTO->setNumIdEstrutura($numIdRepositorioDestino);

      $objEnvioParcialRN = new PenRestricaoEnvioComponentesDigitaisRN();
      $arrObjEnvioParcialDTO = $objEnvioParcialRN->listar($objEnvioParcialDTO);

    if (!is_null($arrObjEnvioParcialDTO) && count($arrObjEnvioParcialDTO) > 0) {
      if (count($arrObjEnvioParcialDTO) > 1) {
        $arrIdUnidadesParaEnvioPendentes = [];
        foreach ($arrObjEnvioParcialDTO as $value) {
            $arrIdUnidadesParaEnvioPendentes[] = $value->getNumIdUnidadePen();
        }

        return in_array($numIdUnidadeDestino, $arrIdUnidadesParaEnvioPendentes);
      } elseif (!empty($arrObjEnvioParcialDTO[0]->getNumIdUnidadePen())) {
          return $arrObjEnvioParcialDTO[0]->getNumIdUnidadePen() == $numIdUnidadeDestino;
      }

        return true;
    }

      return false;
  }

  public function construirProcessoREST($dblIdProcedimento, $arrIdProcessoApensado = null, $parObjMetadadosTramiteAnterior = null, $removerDocumentosNaoAssinados = false)
    {
    if(!isset($dblIdProcedimento)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $dblIdProcedimento não informado.');
    }

  
      $objProcedimentoDTO = $this->consultarProcedimento($dblIdProcedimento);
      $objPenRelHipoteseLegalRN = new PenRelHipoteseLegalEnvioRN();

      $objProcesso = [
      'staTipoProtocolo' => ProcessoEletronicoRN::$STA_TIPO_PROTOCOLO_PROCESSO,
      'protocolo' => mb_convert_encoding($objProcedimentoDTO->getStrProtocoloProcedimentoFormatado(), 'UTF-8', 'ISO-8859-1'),
      'nivelDeSigilo' => $this->obterNivelSigiloPEN($objProcedimentoDTO->getStrStaNivelAcessoLocalProtocolo()),
      'processoDeNegocio' => mb_convert_encoding($this->objProcessoEletronicoRN->reduzirCampoTexto($objProcedimentoDTO->getStrNomeTipoProcedimento(), 100), 'UTF-8', 'ISO-8859-1'),
      'descricao' => mb_convert_encoding($this->objProcessoEletronicoRN->reduzirCampoTexto($objProcedimentoDTO->getStrDescricaoProtocolo(), 100), 'UTF-8', 'ISO-8859-1'),
      'dataHoraDeProducao' => $this->objProcessoEletronicoRN->converterDataWebService($objProcedimentoDTO->getDtaGeracaoProtocolo())
      ];

  
    
      if ($objProcedimentoDTO->getStrStaNivelAcessoLocalProtocolo() == ProtocoloRN::$NA_RESTRITO) {
          $objProcesso['hipoteseLegal'] = [
          'identificacao' => $objPenRelHipoteseLegalRN->getIdHipoteseLegalPEN($objProcedimentoDTO->getNumIdHipoteseLegalProtocolo())
          ];
      }

      $objProcesso = $this->atribuirProdutorProcessoREST($objProcesso, $objProcedimentoDTO->getNumIdUsuarioGeradorProtocolo());
    
      $objProcesso = $this->atribuirDataHoraDeRegistroREST($objProcesso, $objProcedimentoDTO->getDblIdProcedimento());

      $objProcesso = $this->atribuirDocumentosREST($objProcesso, $dblIdProcedimento, $parObjMetadadosTramiteAnterior, $removerDocumentosNaoAssinados);

      $objProcesso = $this->atribuirDadosInteressadosREST($objProcesso, $dblIdProcedimento);
    
      $objProcesso = $this->adicionarProcessosApensadosREST($objProcesso, $arrIdProcessoApensado);
    
      $objProcesso = $this->atribuirDadosHistoricoREST($objProcesso, $dblIdProcedimento);

      $objProcesso['idProcedimentoSEI'] = $dblIdProcedimento;
      return $objProcesso;
  }


    //TODO: Implementar mapeamento de atividades que sero enviadas para barramento (semelhante Protocolo Integrado)
  private function atribuirDadosHistoricoREST($objProcesso, $dblIdProcedimento)
    {
      $objProcedimentoHistoricoDTO = new ProcedimentoHistoricoDTO();
      $objProcedimentoHistoricoDTO->setDblIdProcedimento($dblIdProcedimento);
      $objProcedimentoHistoricoDTO->setStrStaHistorico(ProcedimentoRN::$TH_TOTAL);
      $objProcedimentoHistoricoDTO->setStrSinGerarLinksHistorico('N');

      $objProcedimentoRN = new ProcedimentoRN();
      $objProcedimentoDTO = $objProcedimentoRN->consultarHistoricoRN1025($objProcedimentoHistoricoDTO);
      $arrObjAtividadeDTO = $objProcedimentoDTO->getArrObjAtividadeDTO();

    if($arrObjAtividadeDTO == null || count($arrObjAtividadeDTO) == 0) {
        throw new InfraException("Módulo do Tramita: Não foi possível obter andamentos do processo {$objProcesso['protocolo']}");
    }

      $arrObjOperacao = [];
    foreach ($arrObjAtividadeDTO as $objAtividadeDTO) {

        $objOperacao = [
        'dataHoraOperacao' => $this->objProcessoEletronicoRN->converterDataWebService($objAtividadeDTO->getDthAbertura()),
        'unidadeOperacao' => $objAtividadeDTO->getStrDescricaoUnidade() ? mb_convert_encoding($objAtividadeDTO->getStrDescricaoUnidade(), 'UTF-8', 'ISO-8859-1') : "NA",
        'operacao' => $objAtividadeDTO->getStrNomeTarefa() ? $this->objProcessoEletronicoRN->reduzirCampoTexto(strip_tags(mb_convert_encoding($objAtividadeDTO->getStrNomeTarefa(), 'UTF-8', 'ISO-8859-1')), 1000) : "NA",
        'usuario' => $objAtividadeDTO->getStrNomeUsuarioOrigem() ? mb_convert_encoding($objAtividadeDTO->getStrNomeUsuarioOrigem(), 'UTF-8', 'ISO-8859-1') : "NA"
        ];

        $arrObjOperacao[] = $objOperacao;
    }

      usort(
          $arrObjOperacao, function ($obj1, $obj2) {
              $dt1 = new DateTime($obj1['dataHoraOperacao']);
              $dt2 = new DateTime($obj2['dataHoraOperacao']);
              return $dt1 > $dt2;
          }
      );

      $objProcesso['itensHistorico'] = $arrObjOperacao;

      return $objProcesso;
  }

    /**
     * Muda o estado de um procedimento
     *
     * @param  object $objProcesso
     * @param  string $strStaEstado
     * @throws InfraException
     */
  public static function mudarEstadoProcedimento($objProcesso, $strStaEstado)
    {
    if(!isset($objProcesso)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $objProcesso não informado.');
    }

    try {

        //muda estado do protocolo
        $objProtocoloDTO = new ProtocoloDTO();
        $objProtocoloDTO->setStrStaEstado($strStaEstado);
        $objProtocoloDTO->setDblIdProtocolo($objProcesso->idProcedimentoSEI);

        $objProtocoloRN = new ProtocoloRN();
        $objProtocoloRN->alterarRN0203($objProtocoloDTO);

        $objAtividadeDTO = new AtividadeDTO();
        $objAtividadeDTO->setDblIdProtocolo($objProcesso->idProcedimentoSEI);
        $objAtividadeDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
        $objAtividadeDTO->setNumIdTarefa(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_EXPEDIDO);

        $objAtributoAndamentoDTO = new AtributoAndamentoDTO();
        $objAtributoAndamentoDTO->setStrNome('MOTIVO');
        $objAtributoAndamentoDTO->setStrIdOrigem(null);
        $objAtributoAndamentoDTO->setStrValor('Processo está em processamento devido ao seu trâmite externo para outra unidade.');
        $objAtividadeDTO->setArrObjAtributoAndamentoDTO([$objAtributoAndamentoDTO]);

        $objAtividadeRN = new AtividadeRN();
        $objAtividadeRN->gerarInternaRN0727($objAtividadeDTO);
    }
    catch(Exception $e){
        throw new InfraException('Módulo do Tramita: Erro ao mudar o estado do processo.', $e);
    }

    if (isset($objProcesso->processoApensado) && is_array($objProcesso->processoApensado)) {
      foreach ($objProcesso->processoApensado as $objProcessoApensado) {
          static::mudarEstadoProcedimento($objProcessoApensado, $strStaEstado);
      }
    }
  }

    /**
     * Muda o estado de um procedimento
     *
     * @param  object $objProcesso
     * @param  string $strStaEstado
     * @throws InfraException
     */
  public static function mudarEstadoProcedimentoNormal($objProcesso, $strStaEstado)
    {
      //Muda o estado do Protocolo para normal
      $objProtocoloDTO = new ProtocoloDTO();
      $objProtocoloDTO->setStrStaEstado($strStaEstado);
      $objProtocoloDTO->setDblIdProtocolo($objProcesso->idProcedimentoSEI);

      $objProtocoloRN = new ProtocoloRN();
      $objProtocoloRN->alterarRN0203($objProtocoloDTO);
  }


  public function bloquearProcedimentoExpedicao($objExpedirProcedimentoDTO, $numIdProcedimento)
    {

      $this->objProcessoEletronicoRN->bloquearProcesso($numIdProcedimento);

      $arrObjAtributoAndamentoDTO = [];

      //Seta o repositrio de destino para constar no histórico
      $objAtributoAndamentoDTO = new AtributoAndamentoDTO();
      $objAtributoAndamentoDTO->setStrNome('REPOSITORIO_DESTINO');
      $objAtributoAndamentoDTO->setStrValor($objExpedirProcedimentoDTO->getStrRepositorioDestino());
      $objAtributoAndamentoDTO->setStrIdOrigem($objExpedirProcedimentoDTO->getNumIdRepositorioOrigem());
      $arrObjAtributoAndamentoDTO[] = $objAtributoAndamentoDTO;

      //Compe o atributo que ir compor a estrutura
      $objEstrutura = $this->objProcessoEletronicoRN->consultarEstrutura(
          $objExpedirProcedimentoDTO->getNumIdRepositorioDestino(), $objExpedirProcedimentoDTO->getNumIdUnidadeDestino(), true
      );
        $nome=$objEstrutura->nome;
        $numeroDeIdentificacaoDaEstrutura=$objEstrutura->numeroDeIdentificacaoDaEstrutura;

        $objAtributoAndamentoDTO = new AtributoAndamentoDTO();
        $objAtributoAndamentoDTO->setStrNome('UNIDADE_DESTINO_HIRARQUIA');
        $objAtributoAndamentoDTO->setStrValor($nome);
        $objAtributoAndamentoDTO->setStrIdOrigem($numeroDeIdentificacaoDaEstrutura);
        $arrObjAtributoAndamentoDTO[] = $objAtributoAndamentoDTO;


      //Seta a unidade de destino
      $arrUnidadeDestino = preg_split('/\s?\/\s?/', (string) $objExpedirProcedimentoDTO->getStrUnidadeDestino());
      $arrUnidadeDestino = preg_split('/\s+\-\s+/', current($arrUnidadeDestino));
      $strUnidadeDestino = array_shift($arrUnidadeDestino);

      $objAtributoAndamentoDTO = new AtributoAndamentoDTO();
      $objAtributoAndamentoDTO->setStrNome('UNIDADE_DESTINO');
      $objAtributoAndamentoDTO->setStrValor($strUnidadeDestino);
      $objAtributoAndamentoDTO->setStrIdOrigem($objExpedirProcedimentoDTO->getNumIdUnidadeDestino());
      $arrObjAtributoAndamentoDTO[] = $objAtributoAndamentoDTO;

      $objAtividadeDTO = new AtividadeDTO();
      $objAtividadeDTO->setDblIdProtocolo($numIdProcedimento);
      $objAtividadeDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
      $objAtividadeDTO->setNumIdUsuario(SessaoSEI::getInstance()->getNumIdUsuario());
      $objAtividadeDTO->setNumIdTarefa(ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_EXPEDIDO));
      $objAtividadeDTO->setArrObjAtributoAndamentoDTO($arrObjAtributoAndamentoDTO);

      //Registra o andamento no histrico e
      $objAtividadeRN = new AtividadeRN();
      $atividade = $objAtividadeRN->gerarInternaRN0727($objAtividadeDTO);

      return $atividade->getNumIdAtividade();
  }

    /**
     * Monta o conteudo do campo identificacao.complemento com os metadados
     * complementares do documento (descricao e nome na arvore).
     *
     * O campo tem limite de tamanho validado pelo barramento - o mesmo limite
     * aplicado nas demais atribuicoes deste campo (reduzirCampoTexto(.., 100)).
     * Como json_encode() escapa caracteres nao-ASCII para \uXXXX, o tamanho
     * final nao e previsivel a partir do texto de origem: por isso o ajuste e
     * feito sobre o JSON ja codificado, encurtando alternadamente o campo mais
     * longo ate caber.
     *
     * Sem esse cuidado o barramento rejeita o envio inteiro com o erro
     * "0001 - identificacao.complemento deve possuir tamanho entre os limites
     * estabelecidos", impedindo a tramitacao de qualquer processo cujo documento
     * tenha descricao longa.
     *
     * @param string $parStrDescricao  descricao do documento, em UTF-8
     * @param string $parStrNomeArvore nome na arvore do documento, em UTF-8
     * @return string JSON com no maximo self::TAMANHO_MAXIMO_COMPLEMENTO bytes
     */
  protected function montarComplementoIdentificacao($parStrDescricao, $parStrNomeArvore)
    {
      $strDescricao = (string) $parStrDescricao;
      $strNomeArvore = (string) $parStrNomeArvore;
      $strDescricaoOriginal = $strDescricao;
      $strNomeArvoreOriginal = $strNomeArvore;

      $fnCodificar = function ($strDesc, $strNome) {
        return json_encode(array('descricao' => $strDesc, 'nome_arvore' => $strNome));
      };

      $strJson = $fnCodificar($strDescricao, $strNomeArvore);

      // Encurta um caractere por vez, sempre do campo mais longo, ate o JSON
      // codificado caber no limite.
    while (strlen($strJson) > self::TAMANHO_MAXIMO_COMPLEMENTO
          && (mb_strlen($strDescricao, 'UTF-8') > 0 || mb_strlen($strNomeArvore, 'UTF-8') > 0)) {
      if (mb_strlen($strDescricao, 'UTF-8') >= mb_strlen($strNomeArvore, 'UTF-8')) {
          $strDescricao = mb_substr($strDescricao, 0, mb_strlen($strDescricao, 'UTF-8') - 1, 'UTF-8');
      } else {
          $strNomeArvore = mb_substr($strNomeArvore, 0, mb_strlen($strNomeArvore, 'UTF-8') - 1, 'UTF-8');
      }

      $strJson = $fnCodificar($strDescricao, $strNomeArvore);
    }

      // Sinaliza ao usuario do orgao de destino que o texto foi truncado.
      // A marca substitui caracteres ja existentes, entao nao aumenta o JSON.
      $strDescricao = $this->marcarTruncamento($strDescricao, $strDescricaoOriginal);
      $strNomeArvore = $this->marcarTruncamento($strNomeArvore, $strNomeArvoreOriginal);

      return $fnCodificar($strDescricao, $strNomeArvore);
  }

    /**
     * Acrescenta reticencias ao texto quando ele foi encurtado, sem alterar o
     * numero de caracteres.
     */
  private function marcarTruncamento($strTexto, $strTextoOriginal)
    {
    if ($strTexto === $strTextoOriginal) {
      return $strTexto;
    }

      $strMarca = ' ...';
      $numCaracteres = mb_strlen($strTexto, 'UTF-8');

    if ($numCaracteres <= mb_strlen($strMarca, 'UTF-8')) {
      return $strTexto;
    }

      return mb_substr($strTexto, 0, $numCaracteres - mb_strlen($strMarca, 'UTF-8'), 'UTF-8') . $strMarca;
  }

  public function desbloquearProcessoExpedicao($numIdProcedimento)
    {
      ProcessoEletronicoRN::desbloquearProcesso($numIdProcedimento);
  }

  public function registrarAndamentoExpedicaoAbortada($dblIdProtocolo)
    {
      //Seta todos os atributos do histórico de aborto da expedio
      $objAtividadeDTO = new AtividadeDTO();
      $objAtividadeDTO->setDblIdProtocolo($dblIdProtocolo);
      $objAtividadeDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
      $objAtividadeDTO->setNumIdUsuario(SessaoSEI::getInstance()->getNumIdUsuario());
      $objAtividadeDTO->setNumIdTarefa(ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_ABORTADO));
      $objAtividadeDTO->setArrObjAtributoAndamentoDTO([]);

      //Gera o andamento de expedio abortada
      $objAtividadeRN = new AtividadeRN();
      $objAtividadeRN->gerarInternaRN0727($objAtividadeDTO);
  }

  public static function receberRecusaProcedimento($motivo, $unidade_destino, $idProtocolo, $numUnidadeDestino = null)
    {
    try{
        //Muda o status do protocolo para "Normal"
        $arrObjAtributoAndamentoDTO = [];

        $objAtributoAndamentoDTO = new AtributoAndamentoDTO();
        $objAtributoAndamentoDTO->setStrNome('MOTIVO');
        $objAtributoAndamentoDTO->setStrValor($motivo);
        $objAtributoAndamentoDTO->setStrIdOrigem($numUnidadeDestino);
        $arrObjAtributoAndamentoDTO[] = $objAtributoAndamentoDTO;

        $objAtributoAndamentoDTO = new AtributoAndamentoDTO();
        $objAtributoAndamentoDTO->setStrNome('UNIDADE_DESTINO');
        $objAtributoAndamentoDTO->setStrValor($unidade_destino);
        $objAtributoAndamentoDTO->setStrIdOrigem($numUnidadeDestino);
        $arrObjAtributoAndamentoDTO[] = $objAtributoAndamentoDTO;

        $objAtividadeDTO = new AtividadeDTO();
        $objAtividadeDTO->setDblIdProtocolo($idProtocolo);
        $objAtividadeDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
        $objAtividadeDTO->setNumIdTarefa(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_TRAMITE_RECUSADO);
        $objAtividadeDTO->setArrObjAtributoAndamentoDTO($arrObjAtributoAndamentoDTO);

        $objAtividadeRN = new AtividadeRN();
        $atividade = $objAtividadeRN->gerarInternaRN0727($objAtividadeDTO);

        $objProtocoloDTO = new ProtocoloDTO();
        $objProtocoloDTO->setStrStaEstado(ProtocoloRN::$TE_NORMAL);
        $objProtocoloDTO->setDblIdProtocolo($idProtocolo);

        $objProtocoloRN = new ProtocoloRN();
        $objProtocoloRN->alterarRN0203($objProtocoloDTO);


    }catch (InfraException $e){
        throw new InfraException($e->getStrDescricao());
    }
    catch(Exception $e){
        throw new InfraException($e->getMessage());
    }
  }

  private function atribuirDataHoraDeRegistroREST($objContexto, $dblIdProcedimento, $dblIdDocumento = null)
    {
      //Validar parâmetro $objContexto
    if(!isset($objContexto)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $objContexto não informado.');
    }

      //Validar parâmetro $dbIdProcedimento
    if(!isset($dblIdProcedimento)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $dbIdProcedimento não informado.');
    }

      $objProcedimentoHistoricoDTO = new ProcedimentoHistoricoDTO();
      $objProcedimentoHistoricoDTO->setDblIdProcedimento($dblIdProcedimento);
      $objProcedimentoHistoricoDTO->setStrStaHistorico(ProcedimentoRN::$TH_TOTAL);
      $objProcedimentoHistoricoDTO->adicionarCriterio(['IdTarefa', 'IdTarefa'], [InfraDTO::$OPER_IGUAL, InfraDTO::$OPER_IGUAL], [TarefaRN::$TI_GERACAO_PROCEDIMENTO, ProcessoeletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_RECEBIDO], InfraDTO::$OPER_LOGICO_OR);
      $objProcedimentoHistoricoDTO->setStrSinGerarLinksHistorico('N');
      $objProcedimentoHistoricoDTO->setNumMaxRegistrosRetorno(1);
      $objProcedimentoHistoricoDTO->setOrdNumIdTarefa(InfraDTO::$TIPO_ORDENACAO_ASC);

    if(isset($dblIdDocumento)) {
        $objProcedimentoHistoricoDTO->setDblIdDocumento($dblIdDocumento);
        $objProcedimentoHistoricoDTO->setNumIdTarefa([TarefaRN::$TI_GERACAO_DOCUMENTO, TarefaRN::$TI_RECEBIMENTO_DOCUMENTO, TarefaRN::$TI_DOCUMENTO_MOVIDO_DO_PROCESSO], InfraDTO::$OPER_IN);
    }

      $objProcedimentoDTOHistorico = $this->objProcedimentoRN->consultarHistoricoRN1025($objProcedimentoHistoricoDTO);
      $arrObjAtividadeDTOHistorico = $objProcedimentoDTOHistorico->getArrObjAtividadeDTO();

    if(isset($arrObjAtividadeDTOHistorico) && count($arrObjAtividadeDTOHistorico) == 1) {
        $objContexto['dataHoraDeRegistro'] = $this->objProcessoEletronicoRN->converterDataWebService($arrObjAtividadeDTOHistorico[0]->getDthAbertura());
    }

      return $objContexto;
  }
    
  private function atribuirProdutorProcessoREST($objProcesso, $dblIdProcedimento)
    {
    if(!isset($objProcesso)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $objProcesso não informado.');
    }

      $objUsuarioProdutor = $this->consultarUsuario($dblIdProcedimento);
    if (isset($objUsuarioProdutor)) {
        // Dados do produtor do processo
        $objProcesso['produtor'] = [
          'nome' => mb_convert_encoding($this->objProcessoEletronicoRN->reduzirCampoTexto($objUsuarioProdutor->getStrNome(), 150), 'UTF-8', 'ISO-8859-1'),
          'tipo' => self::STA_TIPO_PESSOA_FISICA
        ];

        if ($objUsuarioProdutor->getDblCpfContato()) {
            $objProcesso['produtor']['numeroDeIdentificacao'] = $objUsuarioProdutor->getDblCpfContato();
        }
        // TODO: Informar dados da estrutura organizacional (estruturaOrganizacional)
    }
      
      $objUnidadeGeradora = $this->consultarUnidade($dblIdProcedimento);
    if (isset($objUnidadeGeradora)) {
        $objProcesso['produtor']['unidade'] = [
          'nome' => mb_convert_encoding($this->objProcessoEletronicoRN->reduzirCampoTexto($objUnidadeGeradora->getStrDescricao(), 150), 'UTF-8', 'ISO-8859-1'),
          'tipo' => self::STA_TIPO_PESSOA_ORGAOPUBLICO
        ];
        // TODO: Informar dados da estrutura organizacional (estruturaOrganizacional)
    }

      return $objProcesso;
  }


  private function atribuirDadosInteressadosREST($objProcesso, $dblIdProcedimento)
    {
    if (!isset($objProcesso)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $objProcesso não informado.');
    }
    
      $arrParticipantesDTO = $this->listarInteressados($dblIdProcedimento);
    
    if (isset($arrParticipantesDTO) && count($arrParticipantesDTO) > 0) {
        $objProcesso['interessados'] = [];
    
      foreach ($arrParticipantesDTO as $participanteDTO) {
          $interessado = [
          'nome' => mb_convert_encoding($this->objProcessoEletronicoRN->reduzirCampoTexto($participanteDTO->getStrNomeContato(), 150), 'UTF-8', 'ISO-8859-1')
          ];
          $objProcesso['interessados'][] = $interessado;
      }
    } 
      
      return $objProcesso;
  }

  // TODO: Diminuir complexidade deste método, extraindo parte de sua lógica para métodos auxiliares, como por exemplo a construção do array de documentos e a verificação de documentos não assinados
  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded
  private function atribuirDocumentosREST($objProcesso, $dblIdProcedimento, $parObjMetadadosTramiteAnterior, $removerDocumentosNaoAssinados = false)
    {

       
    if(!isset($objProcesso)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $objProcesso não informado.');
    }

      $arrDocumentosRelacionados = $this->listarDocumentosRelacionados($dblIdProcedimento);

    if(!isset($arrDocumentosRelacionados)) {
        throw new InfraException('Módulo do Tramita: Documentos não encontrados.');
    }

      $arrObjCompIndexadoPorIdDocumentoDTO = [];
      $objProcessoEletronicoPesquisaDTO = new ProcessoEletronicoDTO();
      $objProcessoEletronicoPesquisaDTO->setDblIdProcedimento($dblIdProcedimento);
      $objUltimoTramiteRecebidoDTO = $this->objProcessoEletronicoRN->consultarUltimoTramiteRecebido($objProcessoEletronicoPesquisaDTO);
    if(!is_null($objUltimoTramiteRecebidoDTO)) {
      if ($this->objProcessoEletronicoRN->possuiComponentesComDocumentoReferenciado($objUltimoTramiteRecebidoDTO)) {
          $arrObjComponentesDigitaisDTO = $this->objProcessoEletronicoRN->listarComponentesDigitais($objUltimoTramiteRecebidoDTO);
          $arrObjCompIndexadoPorIdDocumentoDTO = InfraArray::indexarArrInfraDTO($arrObjComponentesDigitaisDTO, 'IdDocumento');
      }
    }
      
      $objProcesso['documentos'] = [];
      $ordemDocumento = 1;
    foreach ($arrDocumentosRelacionados as $ordem => $objDocumentosRelacionados) {
        $documentoDTO = $objDocumentosRelacionados["Documento"];
        $staAssociacao = $objDocumentosRelacionados["StaAssociacao"];

      if ($removerDocumentosNaoAssinados && $documentoDTO->getStrStaDocumento() == DocumentoRN::$TD_EDITOR_INTERNO) {
        $objAssinaturaDTO = new AssinaturaDTO();
        $objAssinaturaDTO->retNumIdAssinatura();
        $objAssinaturaDTO->setDblIdDocumento($documentoDTO->getDblIdDocumento());

        $objAssinaturaRN = new AssinaturaRN();
        if ($objAssinaturaRN->contarRN1324($objAssinaturaDTO) == 0) {
          // Documento não assinado, então não será incluído no envio
          $this->gravarLogDebug('Módulo do Tramita: Documento ' . $documentoDTO->getDblIdDocumento() . ' removido do envio por não ser assinado.');
          continue;
        }
      }

        $objPenRelHipoteseLegalRN = new PenRelHipoteseLegalEnvioRN();

        //Considera o número/nome do documento externo para descrição do documento
        $boolDocumentoRecebidoComNumero = $documentoDTO->getStrStaProtocoloProtocolo() == ProtocoloRN::$TP_DOCUMENTO_RECEBIDO && $documentoDTO->getStrNumero() != null;
        $strDescricaoDocumento = ($boolDocumentoRecebidoComNumero) ? $documentoDTO->getStrNumero() : "***";

        $documento = []; // Inicializando $documento como um array
        $documento['ordem'] = $ordemDocumento;
        $documento['descricao'] = mb_convert_encoding($this->objProcessoEletronicoRN->reduzirCampoTexto($strDescricaoDocumento, 100), 'UTF-8', 'ISO-8859-1');
        
        
        $documento['retirado'] = ($documentoDTO->getStrStaEstadoProtocolo() == ProtocoloRN::$TE_DOCUMENTO_CANCELADO) ? true : false;
        $documento['nivelDeSigilo'] = $this->obterNivelSigiloPEN($documentoDTO->getStrStaNivelAcessoLocalProtocolo());

        //Verifica se o documento faz parte de outro processo devido à sua anexação ou à sua movimentação
      if($staAssociacao != RelProtocoloProtocoloRN::$TA_DOCUMENTO_MOVIDO) {
        if ($documentoDTO->getStrProtocoloProcedimentoFormatado() != $objProcesso['protocolo']) {
          // Caso o documento não tenha sido movido, seu protocolo é diferente devido à sua anexação à outro processo
          $documento['protocoloDoProcessoAnexado'] = $documentoDTO->getStrProtocoloProcedimentoFormatado();
          $documento['idProcedimentoAnexadoSEI'] = $documentoDTO->getDblIdProcedimento();
            
        }
      } else {
          // Em caso de documento movido, ele será tratado como cancelado para trâmites externos
          $documento['retirado'] = true;
      }
      if($documentoDTO->getStrStaNivelAcessoLocalProtocolo() == ProtocoloRN::$NA_RESTRITO) {
          $documento['hipoteseLegal'] = []; // Inicializando a chave 'hipoteseLegal' como um array
          $documento['hipoteseLegal']['identificacao'] = $objPenRelHipoteseLegalRN->getIdHipoteseLegalPEN($documentoDTO->getNumIdHipoteseLegalProtocolo());          
          //TODO: Adicionar nome da hipótese legal atribuida ao documento
      }
        $documento['dataHoraDeProducao'] = $this->objProcessoEletronicoRN->converterDataWebService($documentoDTO->getDtaGeracaoProtocolo());
        $documento['dataHoraDeRegistro'] = $this->objProcessoEletronicoRN->converterDataWebService($documentoDTO->getDtaGeracaoProtocolo());
        $documento['produtor'] = []; // Inicializando a chave 'produtor' como um array        
        $usuarioDTO = $this->consultarUsuario($documentoDTO->getNumIdUsuarioGeradorProtocolo());
      if(isset($usuarioDTO)) {
          $documento['produtor']['nome'] = mb_convert_encoding($this->objProcessoEletronicoRN->reduzirCampoTexto($usuarioDTO->getStrNome(), 150), 'UTF-8', 'ISO-8859-1');
          $documento['produtor']['numeroDeIdentificacao'] = $usuarioDTO->getDblCpfContato();
          // TODO: Obter tipo de pessoa física dos contextos/contatos do SEI
          $documento['produtor']['tipo'] = self::STA_TIPO_PESSOA_FISICA;
          
      }
        $unidadeDTO = $this->consultarUnidade($documentoDTO->getNumIdUnidadeResponsavel());
      if(isset($unidadeDTO)) {
          $documento['produtor']['unidade'] = []; // Inicializando a chave 'unidade' como um array
          $documento['produtor']['unidade']['nome'] = mb_convert_encoding($this->objProcessoEletronicoRN->reduzirCampoTexto($unidadeDTO->getStrDescricao(), 150), 'UTF-8', 'ISO-8859-1');
          $documento['produtor']['unidade']['tipo'] = self::STA_TIPO_PESSOA_ORGAOPUBLICO;

          //TODO: Informar dados da estrutura organizacional (estruturaOrganizacional)
      }
      if(array_key_exists($documentoDTO->getDblIdDocumento(), $arrObjCompIndexadoPorIdDocumentoDTO)) {
          $objComponenteDigitalDTO = $arrObjCompIndexadoPorIdDocumentoDTO[$documentoDTO->getDblIdDocumento()];
        if(!empty($objComponenteDigitalDTO->getNumOrdemDocumentoReferenciado())) {
            $documento['ordemDoDocumentoReferenciado'] = $objComponenteDigitalDTO->getNumOrdemDocumentoReferenciado();
        }
      }
        $documento['produtor']['numeroDeIdentificacao'] = $documentoDTO->getStrProtocoloDocumentoFormatado();
        $this->atribuirDataHoraDeRegistroREST($documento, $documentoDTO->getDblIdProcedimento(), $documentoDTO->getDblIdDocumento());
        $documento = $this->atribuirEspecieDocumentalREST($documento, $documentoDTO, $parObjMetadadosTramiteAnterior);
        $documento = $this->atribuirNumeracaoDocumentoREST($documento, $documentoDTO);
        
        $documento['identificacao']['complemento'] = $this->montarComplementoIdentificacao(
            mb_convert_encoding($documentoDTO->getStrDescricaoProtocolo(), 'UTF-8', 'ISO-8859-1'),
            mb_convert_encoding($documentoDTO->getStrNomeArvore(), 'UTF-8', 'ISO-8859-1')
        );

      if($documento['retirado'] === true) {
          $objComponenteDigitalDTO = new ComponenteDigitalDTO();
          $objComponenteDigitalDTO->retTodos();
          $objComponenteDigitalDTO->setDblIdDocumento($documentoDTO->getDblIdDocumento());
          $objComponenteDigitalBD = new ComponenteDigitalBD($this->getObjInfraIBanco());
       
        if($objComponenteDigitalBD->contar($objComponenteDigitalDTO) > 0) {
            $arrobjComponenteDigitalDTO = $this->listarComponentesDigitaisDocumentoRetirado($objComponenteDigitalBD, $objComponenteDigitalDTO);
          foreach ($arrobjComponenteDigitalDTO as $key => $componenteDigital) {
            $objComponenteDigital = array();
            $objComponenteDigital['ordem'] = $key + 1;
            $objComponenteDigital['nome'] = mb_convert_encoding($componenteDigital->getStrNome(), 'UTF-8', 'ISO-8859-1');
            $objComponenteDigital['hash'] = [
              'algoritmo' => $componenteDigital->getStrAlgoritmoHash(),
              'conteudo' => $componenteDigital->getStrHashConteudo()
            ];

            $objComponenteDigital['tamanhoEmBytes'] = $componenteDigital->getNumTamanho();
            $objComponenteDigital['mimeType'] = $componenteDigital->getStrMimeType();
            $objComponenteDigital['tipoDeConteudo'] = $componenteDigital->getStrTipoConteudo();
            $objComponenteDigital['idAnexo'] = $componenteDigital->getNumIdAnexo();

            if($componenteDigital->getStrMimeType() == 'outro') {
                $objComponenteDigital['dadosComplementaresDoTipoDeArquivo'] = 'outro';
            }

            $objComponenteDigital = $this->atribuirDadosAssinaturaDigitalREST($documentoDTO, $objComponenteDigital, $componenteDigital->getStrHashConteudo());
            $documento['componentesDigitais'][] = $objComponenteDigital;
          }

        }else{
            $documento = $this->atribuirComponentesDigitaisREST($documento, $documentoDTO, $dblIdProcedimento);
        }
      }else{
          $documento = $this->atribuirComponentesDigitaisREST($documento, $documentoDTO, $dblIdProcedimento);
      }
        // TODO: Necessário tratar informações abaixo
        //- protocoloDoDocumentoAnexado
        //- protocoloDoProcessoAnexado
        //- protocoloAnterior
        //- historico
        $documento['idDocumentoSEI'] = $documentoDTO->getDblIdDocumento();
        $objProcesso['documentos'][] = $documento;

        $ordemDocumento++;
    }
      return $objProcesso;
  }


    /**
     * Lista os componentes digitais de um documento retirado, considerando apenas o seu trâmite mais recente.
     *
     * Os componentes digitais são registrados novamente a cada trâmite do documento. Considerar todos os registros
     * faria com que um mesmo componente fosse enviado repetidas vezes, uma para cada trâmite anterior, e o destinatário
     * passaria a tratar o documento como se possuísse múltiplos componentes digitais.
     *
     * @param  ComponenteDigitalBD  $objComponenteDigitalBD
     * @param  ComponenteDigitalDTO $objComponenteDigitalDTO Filtro com o documento retirado
     * @return ComponenteDigitalDTO[]
     */
  private function listarComponentesDigitaisDocumentoRetirado(ComponenteDigitalBD $objComponenteDigitalBD, ComponenteDigitalDTO $objComponenteDigitalDTO)
    {
      $objComponenteDigitalDTO->setOrd('IdTramite', InfraDTO::$TIPO_ORDENACAO_DESC);
      $objComponenteDigitalDTO->setOrdNumOrdem(InfraDTO::$TIPO_ORDENACAO_ASC);
      $arrObjComponenteDigitalDTO = $objComponenteDigitalBD->listar($objComponenteDigitalDTO);

      $numIdTramiteMaisRecente = $arrObjComponenteDigitalDTO[0]->getNumIdTramite();
      $arrObjComponenteDigitalDTOPorOrdem = [];
    foreach ($arrObjComponenteDigitalDTO as $objComponenteDigitalTramiteDTO) {
        $numOrdem = $objComponenteDigitalTramiteDTO->getNumOrdem();
      if ($objComponenteDigitalTramiteDTO->getNumIdTramite() == $numIdTramiteMaisRecente && !array_key_exists($numOrdem, $arrObjComponenteDigitalDTOPorOrdem)) {
          $arrObjComponenteDigitalDTOPorOrdem[$numOrdem] = $objComponenteDigitalTramiteDTO;
      }
    }

      return array_values($arrObjComponenteDigitalDTOPorOrdem);
  }

  public function atribuirComponentesDigitaisRetirados($documentoDTO)
    {

  }

    /**
     * Obtém a espécie documental relacionada ao documento do processo.
     * A espécie documental, por padrão, é obtida do mapeamento de espécies realizado pelo administrador
     * nas configurações do módulo.
     * Caso o documento tenha sido produzido por outro órgão externamente, a espécie a ser considerada será
     * aquela definida originalmente pelo seu produtor
     *
     * @param  int $parDblIdProcedimento Identificador do processo
     * @param  int $parDblIdDocumento    Identificador do documento
     * @return int Código da espécie documental
     */
  private function atribuirEspecieDocumentalREST($parMetaDocumento, $parDocumentoDTO, $parObjMetadadosTramiteAnterior)
    {
      //Validação dos parâmetros da função
    if(!isset($parDocumentoDTO)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $parDocumentoDTO não informado.');
    }

    if(!isset($parMetaDocumento)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $parMetaDocumento não informado.');
    }
      $numCodigoEspecie = null;
      $strNomeEspecieProdutor = null;
      $dblIdProcedimento = $parDocumentoDTO->getDblIdProcedimento();
      $dblIdDocumento = $parDocumentoDTO->getDblIdDocumento();

      //Inicialmente, busca espécie documental atribuida pelo produtor em trâmite realizado anteriormente
      $objComponenteDigitalDTO = new ComponenteDigitalDTO();
      $objComponenteDigitalDTO->retNumCodigoEspecie();
      $objComponenteDigitalDTO->retStrNomeEspecieProdutor();

      // Verifica se o documento é de um processo anexado ou não e busca no
      // campo correto
    if(isset($parMetaDocumento['idProcedimentoAnexadoSEI'])) {
        $objComponenteDigitalDTO->setDblIdProcedimentoAnexado($dblIdProcedimento);
    }
    else{
        $objComponenteDigitalDTO->setDblIdProcedimento($dblIdProcedimento);
    }
      $objComponenteDigitalDTO->setDblIdDocumento($dblIdDocumento);
      $objComponenteDigitalDTO->setNumMaxRegistrosRetorno(1);
      $objComponenteDigitalDTO->setOrd('IdTramite', InfraDTO::$TIPO_ORDENACAO_DESC);

      $objComponenteDigitalBD = new ComponenteDigitalBD(BancoSEI::getInstance());
      $objComponenteDigitalDTO = $objComponenteDigitalBD->consultar($objComponenteDigitalDTO);

    if($objComponenteDigitalDTO != null) {
        $numCodigoEspecie = $objComponenteDigitalDTO->getNumCodigoEspecie();
        $strNomeEspecieProdutor = mb_convert_encoding($objComponenteDigitalDTO->getStrNomeEspecieProdutor(), 'UTF-8', 'ISO-8859-1');
    }
      //Caso a informação sobre mapeamento esteja nulo, necessário buscar tal informação no Barramento
      //A lista de documentos recuperada do trâmite anterior será indexada pela sua ordem no protocolo e
      //a espécie documental e o nome do produtor serão obtidos para atribuição ao documento
    if($objComponenteDigitalDTO != null && $numCodigoEspecie == null) {
      if(isset($parObjMetadadosTramiteAnterior)) {
          $arrObjMetaDocumentosTramiteAnterior = [];

          //Obtenção de lista de documentos do processo
          $objProcesso = $parObjMetadadosTramiteAnterior->processo;
          $objDocumento = $parObjMetadadosTramiteAnterior->documento;
          $objProtocolo = $objProcesso ?? $objDocumento;

          $arrObjMetaDocumentosTramiteAnterior = ProcessoEletronicoRN::obterDocumentosProtocolo($objProtocolo);
        if(isset($arrObjMetaDocumentosTramiteAnterior) && !is_array($arrObjMetaDocumentosTramiteAnterior)) {
          $arrObjMetaDocumentosTramiteAnterior = [$arrObjMetaDocumentosTramiteAnterior];
        }

          //Indexação dos documentos pela sua ordem
          $arrMetaDocumentosAnteriorIndexado = [];
        foreach ($arrObjMetaDocumentosTramiteAnterior as $objMetaDoc) {
            $arrMetaDocumentosAnteriorIndexado[$objMetaDoc->ordem] = $objMetaDoc;
        }

          //Atribui espécie documental definida pelo produtor do documento e registrado no PEN, caso exista
        if(count($arrMetaDocumentosAnteriorIndexado) > 0 && array_key_exists($parMetaDocumento['ordem'], $arrMetaDocumentosAnteriorIndexado)) {
          if (is_array($arrMetaDocumentosAnteriorIndexado[$parMetaDocumento['ordem']]->especie)) {
              $arrMetaDocumentosAnteriorIndexado[$parMetaDocumento['ordem']]->especie  = (object) $arrMetaDocumentosAnteriorIndexado[$parMetaDocumento['ordem']]->especie;
          }
            $numCodigoEspecie = $arrMetaDocumentosAnteriorIndexado[$parMetaDocumento['ordem']]->especie->codigo;
            $strNomeEspecieProdutor = mb_convert_encoding($arrMetaDocumentosAnteriorIndexado[$parMetaDocumento['ordem']]->especie->nomeNoProdutor, 'UTF-8', 'ISO-8859-1');
        }
      }
    }
      //Aplica o mapeamento de espécies definida pelo administrador para os novos documentos
    if($numCodigoEspecie == null || (isset($numCodigoEspecie) && $numCodigoEspecie == 0)) {
        $numCodigoEspecie = $this->obterEspecieMapeada($parDocumentoDTO->getNumIdSerie());
        $strNomeEspecieProdutor = mb_convert_encoding($parDocumentoDTO->getStrNomeSerie(), 'UTF-8', 'ISO-8859-1');
    }

      $parMetaDocumento['especie'] = ['codigo' => $numCodigoEspecie, 'nomeNoProdutor' => $strNomeEspecieProdutor];
  

      return $parMetaDocumento;
  }

  private function obterEspecieMapeada($parNumIdSerie)
    {
    if(!isset($parNumIdSerie) || $parNumIdSerie == 0) {
        throw new InfraException('Módulo do Tramita: Parâmetro $parNumIdSerie não informado.');
    }

      $objPenRelTipoDocMapEnviadoDTO = new PenRelTipoDocMapEnviadoDTO();
      $objPenRelTipoDocMapEnviadoDTO->setNumIdSerie($parNumIdSerie);
      $objPenRelTipoDocMapEnviadoDTO->retNumCodigoEspecie();

      $objGenericoBD = new GenericoBD($this->getObjInfraIBanco());
      $objPenRelTipoDocMapEnviadoDTO = $objGenericoBD->consultar($objPenRelTipoDocMapEnviadoDTO);
        
      //Mapeamento achado
      $numCodigoEspecieMapeada = isset($objPenRelTipoDocMapEnviadoDTO) ? $objPenRelTipoDocMapEnviadoDTO->getNumCodigoEspecie() : null;
      $numCodigoEspecieMapeada = $numCodigoEspecieMapeada ?: $this->objPenRelTipoDocMapEnviadoRN->consultarEspeciePadrao();
      //O padrão de recebimento está nulo e não achou mapeamento
    if($numCodigoEspecieMapeada == null) {
        $objPenRelTipoDocMapEnviadoDTO = new PenRelTipoDocMapEnviadoDTO();
        $objPenRelTipoDocMapEnviadoDTO->retNumCodigoEspecie();
        $objPenRelTipoDocMapEnviadoDTO->setNumMaxRegistrosRetorno(1);
        $objPenRelTipoDocMapEnviadoDTO = $objGenericoBD->consultar($objPenRelTipoDocMapEnviadoDTO);
        $numCodigoEspecieMapeada = isset($objPenRelTipoDocMapEnviadoDTO) ? $objPenRelTipoDocMapEnviadoDTO->getNumCodigoEspecie() : null;
    }
      
    if(!isset($numCodigoEspecieMapeada)) {
        throw new InfraException("Módulo do Tramita: Não foi encontrado nenhum mapeamento de tipo documental. Código de identificação da espécie documental não pode ser localizada para o tipo de documento {$parNumIdSerie}.");
    }

      return $numCodigoEspecieMapeada;
  }

  private function atribuirComponentesDigitaisREST($objDocumento, DocumentoDTO $objDocumentoDTO, $dblIdProcedimento = null)
    {
    if(!isset($objDocumento)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $objDocumento não informado.');
    }

    if(!isset($objDocumentoDTO)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $objDocumentoDTO não informado.');
    }
      $arrObjDocumentoDTOAssociacao = $this->listarDocumentosRelacionados($dblIdProcedimento, $objDocumentoDTO->getDblIdDocumento());
      $strStaAssociacao = count($arrObjDocumentoDTOAssociacao) == 1 ? $arrObjDocumentoDTOAssociacao[0]['StaAssociacao'] : null;
      $arrObjDadosArquivos = $this->listarDadosArquivos($objDocumentoDTO, $strStaAssociacao);
      $objDocumento['componentesDigitais'] = [];
    foreach ($arrObjDadosArquivos as $numOrdemComponente => $objDadosArquivos) {

      if(!isset($objDadosArquivos) || count($objDadosArquivos) == 0) {
          throw new InfraException('Módulo do Tramita: Erro durante obtenção de informações sobre o componente digital do documento {$objDocumentoDTO->getStrProtocoloDocumentoFormatado()}.');
      }

        $strAlgoritmoHash = self::ALGORITMO_HASH_DOCUMENTO;
        $hashDoComponenteDigital = $objDadosArquivos['HASH_CONTEUDO'];
        $strAlgoritmoHash = $objDadosArquivos['ALGORITMO_HASH_CONTEUDO'];

        //TODO: Revisar tal implementação para atender a gerao de hash de arquivos grandes
        $objComponenteDigital = [];
        $objComponenteDigital['ordem'] = $numOrdemComponente;
        $objComponenteDigital['nome'] = mb_convert_encoding($objDadosArquivos["NOME"], 'UTF-8', 'ISO-8859-1');
        $objComponenteDigital['hash'] = [
        'algoritmo' => $strAlgoritmoHash,
        'conteudo' => $hashDoComponenteDigital
        ];
        $objComponenteDigital['tamanhoEmBytes'] = $objDadosArquivos['TAMANHO'];
        //TODO: Validar os tipos de mimetype de acordo com o WSDL do SEI
        //Caso no identifique o tipo correto, informar o valor [outro]
        $objComponenteDigital['mimeType'] = $objDadosArquivos['MIME_TYPE'];
        $objComponenteDigital['tipoDeConteudo'] = $this->obterTipoDeConteudo($objDadosArquivos['MIME_TYPE']);
        $objComponenteDigital = $this->atribuirDadosAssinaturaDigitalREST($objDocumentoDTO, $objComponenteDigital, $hashDoComponenteDigital);
        if($objDadosArquivos['MIME_TYPE'] == 'outro') {
            $objComponenteDigital['dadosComplementaresDoTipoDeArquivo'] = $objDadosArquivos['dadosComplementaresDoTipoDeArquivo'];
        }

        //TODO: Preencher dados complementares do tipo de arquivo
        //$objComponenteDigital->dadosComplementaresDoTipoDeArquivo = '';

        //TODO: Carregar informações da assinatura digital
        //$this->atribuirAssinaturaEletronica($objComponenteDigital, $objDocumentoDTO);

        if (isset($objDadosArquivos['ID_ANEXO']) && !empty($objDadosArquivos['ID_ANEXO'])) {
            $objComponenteDigital['idAnexo'] = $objDadosArquivos['ID_ANEXO'];
        }

        $objDocumento['componentesDigitais'][] = $objComponenteDigital;
    }
      return $objDocumento;
  }


    /**
     * Atribui a informação textual das tarjas de assinatura em metadados para envio, removendo os conteúdos de script e html
     *
     * @param  DocumentoDTO $objDocumentoDTO
     * @param  stdClass     $objDocumento
     * @param  string       $strHashDocumento
     * @return void
     */
  public function atribuirDadosAssinaturaDigitalREST($objDocumentoDTO, $objComponenteDigital, $strHashDocumento)
    {
      $objDocumentoDTOTarjas = new DocumentoDTO();
      $objDocumentoDTOTarjas->retDblIdDocumento();
      $objDocumentoDTOTarjas->retStrNomeSerie();
      $objDocumentoDTOTarjas->retStrProtocoloDocumentoFormatado();
      $objDocumentoDTOTarjas->retStrProtocoloProcedimentoFormatado();
      $objDocumentoDTOTarjas->retStrCrcAssinatura();
      $objDocumentoDTOTarjas->retStrQrCodeAssinatura();
      $objDocumentoDTOTarjas->retObjPublicacaoDTO();
      $objDocumentoDTOTarjas->retNumIdConjuntoEstilos();
      $objDocumentoDTOTarjas->retStrSinBloqueado();
      $objDocumentoDTOTarjas->retStrStaDocumento();
      $objDocumentoDTOTarjas->retStrStaProtocoloProtocolo();
      $objDocumentoDTOTarjas->retNumIdUnidadeGeradoraProtocolo();
      $objDocumentoDTOTarjas->retStrDescricaoTipoConferencia();
      $objDocumentoDTOTarjas->setDblIdDocumento($objDocumentoDTO->getDblIdDocumento());

      $objDocumentoRN = new DocumentoRN();
      $objDocumentoDTOTarjas = $objDocumentoRN->consultarRN0005($objDocumentoDTOTarjas);

      $dataTarjas = [];
      $arrObjTarjas = $this->listarTarjasHTML($objDocumentoDTOTarjas);
    foreach ($arrObjTarjas as $strConteudoTarja) {
        $strConteudoTarja = trim(strip_tags($strConteudoTarja));
      if (!empty($strConteudoTarja)) {
        $dataTarjas[] = html_entity_decode($strConteudoTarja);
      }
    }

      $objAssinaturaDTO = new AssinaturaDTO();
      $objAssinaturaDTO->setDblIdDocumento($objDocumentoDTO->getDblIdDocumento());
      $objAssinaturaDTO->retNumIdAtividade();
      $objAssinaturaDTO->retStrStaFormaAutenticacao();
      $objAssinaturaDTO->retStrP7sBase64();
      $objAssinaturaDTO->retDblCpf();
      $objAssinaturaDTO->retStrNome();
      $objAssinaturaDTO->retStrTratamento();
      $objAssinaturaDTO->retStrNumeroSerieCertificado();
      $objAssinaturaDTO->retStrModuloOrigem();
      $resAssinatura = $this->objAssinaturaRN->listarRN1323($objAssinaturaDTO);

      $arrayTarefas = [
          TarefaRN::$TI_ASSINATURA_DOCUMENTO,
          TarefaRN::$TI_AUTENTICACAO_DOCUMENTO
      ];
      if (class_exists(AssinaturaEletronicaIntegracao::class)){
        $objAssinEletronicaControladorRN = new AssinEletronicaControladorRN();
        $arrayTarefas[] = $objAssinEletronicaControladorRN->obterIdTarefaModulo(AssinEletronicaControladorRN::$TI_ASSINATURA_ELETRONICA_DESTACADA_DOCUMENTO);
        $arrayTarefas[] = $objAssinEletronicaControladorRN->obterIdTarefaModulo(AssinEletronicaControladorRN::$TI_ASSINATURA_ELETRONICA_ASSINAR_EXTERNO);
      }

      foreach ($resAssinatura as $keyOrder => $assinatura) {
        $objAtividadeDTO = new AtividadeDTO();
        $objAtividadeDTO->setNumIdAtividade($assinatura->getNumIdAtividade()); //7
        $objAtividadeDTO->setNumIdTarefa($arrayTarefas, InfraDTO::$OPER_IN); // 5, 115
        $objAtividadeDTO->retDthAbertura();
        $objAtividadeDTO->retNumIdAtividade();
        $objAtividadeRN = new AtividadeRN();
        $objAtividade = $objAtividadeRN->consultarRN0033($objAtividadeDTO);

        $objAssinaturaDigital = [];
        $objAssinaturaDigital['razao'] = mb_convert_encoding($dataTarjas[$keyOrder], 'UTF-8', 'ISO-8859-1');
        $objAssinaturaDigital['dataHora'] = $this->objProcessoEletronicoRN->converterDataWebService($objAtividade->getDthAbertura()); 
        
         $objAssinaturaDigital['hash'] = [
        'algoritmo' => self::ALGORITMO_HASH_ASSINATURA,
        'conteudo' => $assinatura->getStrP7sBase64() ? $strHashDocumento : 'vazio'
         ];
         $objAssinaturaDigital['cadeiaDoCertificado'] = [
         'formato' => 'PKCS7',
         'conteudo' => $assinatura->getStrP7sBase64() ?: 'vazio'
         ]; 

          $observacaoAssinaturas = [
            'cpf' => $assinatura->getDblCpf() ?: null,
            'nome' => $assinatura->getStrNome(), 
            'cargo' => $assinatura->getStrTratamento(),
            'observacao' => [
              'forma_autenticacao' => $assinatura->getStrStaFormaAutenticacao(),
              'numero_serie' => $assinatura->getStrNumeroSerieCertificado(),
              'modulo_origem' => $assinatura->getStrModuloOrigem() ?: null
            ]
          ];
            
          if (class_exists(AssinaturaEletronicaIntegracao::class) && (is_null($observacaoAssinaturas['cpf']) || is_null($observacaoAssinaturas['observacao']['numero_serie']))) {
            $objValidarAssinaturaDTO = new ValidarAssinaturaDTO();
            $objValidarAssinaturaDTO->setNumIdDocumento($objDocumentoDTO->getDblIdDocumento());
            $objValidarAssinaturaDTO->retTodos();
            $objValidarAssinaturaRN = new ValidarAssinaturaRN();
            $arrObjValidarAssinaturaDTO = $objValidarAssinaturaRN->listar($objValidarAssinaturaDTO);
            foreach ($arrObjValidarAssinaturaDTO as $objValidarAssinaturaDTO) {
              if ((strtoupper($assinatura->getStrNumeroSerieCertificado()) == strtoupper($objValidarAssinaturaDTO->getStrSerieCertificado())) || 
              preg_replace('/^[^_]*_|\.p7s$/i', '', $objValidarAssinaturaDTO->getStrNomeArquivo()) == trim(strtoupper($assinatura->getStrNome()))) {
                $observacaoAssinaturas['cpf'] = preg_replace('/[^0-9]/', '', $objValidarAssinaturaDTO->getStrIdentificadorAssinante());
                $observacaoAssinaturas['observacao']['numero_serie'] = $objValidarAssinaturaDTO->getStrSerieCertificado();
              }
            }
          }

          $objAssinaturaDigital['cpf'] = $observacaoAssinaturas['cpf'];
          //Issue #1178: quando nome ou cargo/tratamento nao esta no banco, envia o texto padrao
          //"Informacao inexistente" em vez de campo vazio, evitando recusa por orgaos com SEI 5.1.0+.
          $objAssinaturaDigital['nome'] = $this->objProcessoEletronicoRN->obterDadoAssinaturaOuPadrao($observacaoAssinaturas['nome']);
          $objAssinaturaDigital['cargo'] = $this->objProcessoEletronicoRN->obterDadoAssinaturaOuPadrao($observacaoAssinaturas['cargo']);
          $objAssinaturaDigital['observacao'] = json_encode($observacaoAssinaturas['observacao']);

          $objComponenteDigital['assinaturasDigitais'][] = $objAssinaturaDigital; 
      }

      return $objComponenteDigital;
  }

  private function consultarComponenteDigital($parDblIdDocumento)
    {
      $objComponenteDigitalDTO = new ComponenteDigitalDTO();
      $objComponenteDigitalDTO->setDblIdDocumento($parDblIdDocumento);
      $objComponenteDigitalDTO->setNumMaxRegistrosRetorno(1);
      $objComponenteDigitalDTO->setOrd('IdTramite', InfraDTO::$TIPO_ORDENACAO_DESC);
      $objComponenteDigitalDTO->retTodos();

      $objComponenteDigitalBD = new ComponenteDigitalBD($this->getObjInfraIBanco());
      $arrObjComponenteDigitalDTO = $objComponenteDigitalBD->listar($objComponenteDigitalDTO);
      return (count($arrObjComponenteDigitalDTO) > 0) ? $arrObjComponenteDigitalDTO[0] : null;
  }

    // phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded
  private function obterDadosArquivo(DocumentoDTO $objDocumentoDTO, $paramStrStaAssociacao, $bolMultiplosComponentes = false, $numOrdemComponenteDigital = 1)
    {
    if(!isset($objDocumentoDTO)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $objDocumentoDTO não informado.');
    }

      $objInformacaoArquivo = [];
      $objInformacaoArquivo['ALGORITMO_HASH_CONTEUDO'] = self::ALGORITMO_HASH_DOCUMENTO;
      $strProtocoloDocumentoFormatado = $objDocumentoDTO->getStrProtocoloDocumentoFormatado();

    if($objDocumentoDTO->getStrStaDocumento() == DocumentoRN::$TD_EDITOR_INTERNO) {
        $strConteudoAssinatura = null;
        $objComponenteDigital = $this->consultarComponenteDigital($objDocumentoDTO->getDblIdDocumento());
        $hashDoComponenteDigitalAnterior = (isset($objComponenteDigital)) ? $objComponenteDigital->getStrHashConteudo() : null;

        // Inicialmente, busca o conteúdo original que foi enviado anteriormente pelo Tramita.gov.br, evitando a geração
        // dinâmica de uma nova versão do documento, o que pode acarretar falhas de hash
        $strConteudoFS = $this->recuperarConteudoComponenteImutavel($objDocumentoDTO);
      if(!empty($strConteudoFS)) {
          $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoFS, true));
        if(isset($hashDoComponenteDigitalAnterior) && $hashDoComponenteDigital == $hashDoComponenteDigitalAnterior) {
          $strConteudoAssinatura = $strConteudoFS;
        }
      }

      if(empty($strConteudoAssinatura)) {
          $strConteudoAssinatura = $this->obterConteudoInternoAssinatura($objDocumentoDTO);
          $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoAssinatura, true));

          //Busca registro de tramitações anteriores para este componente digital para identificar se o Barramento do PEN já havia registrado o hash do documento gerado da
          //forma antiga, ou seja, considerando o link do Número SEI. Este link foi removido para manter o padrão de conteúdo de documentos utilizado pelo SEI para assinatura
          //Para não bloquear os documentos gerados anteriormente, aqueles já registrados pelo Barramento com o hash antigo deverão manter a geração de conteúdo anteriormente utilizada.
        if(isset($hashDoComponenteDigitalAnterior) && ($hashDoComponenteDigitalAnterior <> $hashDoComponenteDigital)) {
            $strConteudoAssinatura = $this->obterConteudoInternoAssinatura($objDocumentoDTO, true);
        }

          //Testa o hash com a tarja de validação contendo antigos URLs do órgão
          $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoAssinatura, true));
          $objConfiguracaoModPEN = ConfiguracaoModPEN::getInstance();
          $arrControleURL = $objConfiguracaoModPEN->getValor("PEN", "ControleURL", false);

        if($arrControleURL!=null && isset($hashDoComponenteDigitalAnterior) && $hashDoComponenteDigital <> $hashDoComponenteDigitalAnterior) {

          foreach($arrControleURL["antigos"] as $urlAntigos){
              $dadosURL=[
              "atual"=>$arrControleURL["atual"],
              "antigo"=>$urlAntigos,
              ];
              $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoAssinatura, true));
              if(isset($hashDoComponenteDigitalAnterior) && ($hashDoComponenteDigitalAnterior <> $hashDoComponenteDigital)) {
                  $strConteudoAssinatura = $this->obterConteudoInternoAssinatura($objDocumentoDTO, false, false, $dadosURL);
              }

              //verificar versao SEI4
              $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoAssinatura, true));
              if(InfraUtil::compararVersoes(SEI_VERSAO, ">=", "4.0.0") && isset($hashDoComponenteDigitalAnterior) && ($hashDoComponenteDigitalAnterior <> $hashDoComponenteDigital)) {
                  $strConteudoAssinatura = $this->obterConteudoInternoAssinatura($objDocumentoDTO, false, false, $dadosURL, true);
              }

              //verificar versao SEI4 e verificar se a sigla do sistema mudou para SUPER
              $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoAssinatura, true));
              if(InfraUtil::compararVersoes(SEI_VERSAO, ">=", "4.0.0") && isset($hashDoComponenteDigitalAnterior) && ($hashDoComponenteDigitalAnterior <> $hashDoComponenteDigital)) {
                  $strConteudoAssinatura = $this->obterConteudoInternoAssinatura($objDocumentoDTO, false, false, $dadosURL, true, false, true);
              }
          }
        }

          //Caso o hash ainda esteja inconsistente iremos usar a logica do  SEI 3.1.0
          $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoAssinatura, true));
        if(isset($hashDoComponenteDigitalAnterior) && $hashDoComponenteDigital <> $hashDoComponenteDigitalAnterior) {
            $strConteudoAssinatura = $this->obterConteudoInternoAssinatura($objDocumentoDTO, false, true);
        }

          //Caso o hash ainda esteja inconsistente iremos usar a logica do  SEI 3.1.0
          // e verificar se a sigla do sistema mudou para SUPER
          $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoAssinatura, true));
        if(isset($hashDoComponenteDigitalAnterior) && $hashDoComponenteDigital <> $hashDoComponenteDigitalAnterior) {
            $strConteudoAssinatura = $this->obterConteudoInternoAssinatura($objDocumentoDTO, false, true, null, false, false, true);
        }

          //Caso o hash ainda esteja inconsistente testaremos o caso de uso envio SEI4 e atualizado pra SEI4.0.3
          $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoAssinatura, true));
        if(InfraUtil::compararVersoes(SEI_VERSAO, ">=", "4.0.0") && isset($hashDoComponenteDigitalAnterior) && $hashDoComponenteDigital <> $hashDoComponenteDigitalAnterior) {
            $strConteudoAssinatura = $this->obterConteudoInternoAssinatura($objDocumentoDTO, false, false, null, true, true);
        }

          //Caso o hash ainda esteja inconsistente testaremos o caso de uso envio SEI4 e atualizado pra SEI4.0.3
          // e verificar se a sigla do sistema mudou para SUPER
          $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoAssinatura, true));
        if(InfraUtil::compararVersoes(SEI_VERSAO, ">=", "4.0.0") && isset($hashDoComponenteDigitalAnterior) && $hashDoComponenteDigital <> $hashDoComponenteDigitalAnterior) {
            $strConteudoAssinatura = $this->obterConteudoInternoAssinatura($objDocumentoDTO, false, false, null, true, true, true);
        }

          //Caso o hash ainda esteja inconsistente testaremos o caso de uso envio SEI3 e atualizado pra SEI4.0.3
          $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoAssinatura, true));
        if(isset($hashDoComponenteDigitalAnterior) && $hashDoComponenteDigital <> $hashDoComponenteDigitalAnterior) {
            $strConteudoAssinatura = $this->obterConteudoInternoAssinatura($objDocumentoDTO, false, false, null, false, true);
        }

          //Caso o hash ainda esteja inconsistente testaremos o caso de uso envio SEI3 e atualizado pra SEI4.0.3
          // e verificar se a sigla do sistema mudou para SUPER
          $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoAssinatura, true));
        if(isset($hashDoComponenteDigitalAnterior) && $hashDoComponenteDigital <> $hashDoComponenteDigitalAnterior) {
            $strConteudoAssinatura = $this->obterConteudoInternoAssinatura($objDocumentoDTO, false, false, null, false, true, true);
        }

          //Caso o hash ainda esteja inconsistente teremos que forcar a geracao do arquivo usando as funções do sei 3.0.11
          $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoAssinatura, true));
        if(isset($hashDoComponenteDigitalAnterior) && $hashDoComponenteDigital <> $hashDoComponenteDigitalAnterior) {
            $strConteudoAssinatura = $this->obterConteudoInternoAssinatura($objDocumentoDTO, true, true);
        }

          //Caso o hash ainda esteja inconsistente teremos que forcar a geracao do arquivo usando as funções do sei 3.0.11
          $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoAssinatura, true));
        if(isset($hashDoComponenteDigitalAnterior) && $hashDoComponenteDigital <> $hashDoComponenteDigitalAnterior) {
            $strConteudoAssinatura = $this->obterConteudoInternoAssinatura($objDocumentoDTO, true, true, null, false, false, true);
        }
      }


        $objInformacaoArquivo['NOME'] = $strProtocoloDocumentoFormatado . ".html";
        $objInformacaoArquivo['CONTEUDO'] = $strConteudoAssinatura;
        $objInformacaoArquivo['TAMANHO'] = strlen($strConteudoAssinatura);
        $objInformacaoArquivo['MIME_TYPE'] = 'text/html';
        $objInformacaoArquivo['ID_ANEXO'] = null;
        $objInformacaoArquivo['HASH_CONTEUDO'] = $hashDoComponenteDigitalAnterior ?: $hashDoComponenteDigital;

    } else if($objDocumentoDTO->getStrStaProtocoloProtocolo() == ProtocoloRN::$TP_DOCUMENTO_RECEBIDO) {
        $objAnexoDTO = $this->consultarAnexo($objDocumentoDTO->getDblIdDocumento());
      if(isset($objAnexoDTO)) {
          $strCaminhoAnexoTemporario = null;
          $strNomeComponenteDigital = "";
        if($bolMultiplosComponentes) {
          $strCaminhoAnexoCompactado = $this->objAnexoRN->obterLocalizacao($objAnexoDTO);
          [$strCaminhoAnexoTemporario, $strNomeComponenteDigital] = ProcessoEletronicoRN::descompactarComponenteDigital($strCaminhoAnexoCompactado, $numOrdemComponenteDigital);
          $strCaminhoAnexo = $strCaminhoAnexoTemporario;
        } else {
            $strCaminhoAnexo = $this->objAnexoRN->obterLocalizacao($objAnexoDTO);
            $strNomeComponenteDigital = $objAnexoDTO->getStrNome();
        } 

          $strConteudoAssinatura = null;

          $nrTamanhoBytesArquivo = filesize($strCaminhoAnexo);
          [$strDadosComplementares, $strMimeType] = $this->obterDadosComplementaresDoTipoDeArquivo($strCaminhoAnexo, $this->arrPenMimeTypes, $strProtocoloDocumentoFormatado);

          $objInformacaoArquivo['NOME'] = $strNomeComponenteDigital;
          $objInformacaoArquivo['CONTEUDO'] = $strConteudoAssinatura;
          $objInformacaoArquivo['TAMANHO'] = $nrTamanhoBytesArquivo;
          $objInformacaoArquivo['MIME_TYPE'] = $strMimeType;
          $objInformacaoArquivo['ID_ANEXO'] = $objAnexoDTO->getNumIdAnexo();
          $objInformacaoArquivo['dadosComplementaresDoTipoDeArquivo'] = $strDadosComplementares;
          $strHashConteudoAssinatura = hash_file("sha256", $strCaminhoAnexo, true);
          $objInformacaoArquivo['HASH_CONTEUDO'] = base64_encode($strHashConteudoAssinatura);

        if(file_exists($strCaminhoAnexoTemporario)) {
          try {
              unlink(DIR_SEI_TEMP . "/" . basename((string) $strCaminhoAnexoTemporario));
          } catch (Exception $e) {
              LogSEI::getInstance()->gravar($e, InfraLog::$ERRO);
          }
        }

      } elseif ($objDocumentoDTO->getStrStaEstadoProtocolo() == ProtocoloRN::$TE_DOCUMENTO_CANCELADO || $paramStrStaAssociacao == RelProtocoloProtocoloRN::$TA_DOCUMENTO_MOVIDO) {
          //Quando não é localizado um Anexo para um documento cancelado, os dados de componente digital precisam ser enviados
          //pois o Barramento considera o componente digital do documento de forma obrigatória
          $objInformacaoArquivo['NOME'] = 'cancelado.html';
          $objInformacaoArquivo['CONTEUDO'] = "[documento cancelado]";
          $objInformacaoArquivo['TAMANHO'] = 0;
          $objInformacaoArquivo['ID_ANEXO'] = null;
          $objInformacaoArquivo['MIME_TYPE'] = 'text/html';
          $objInformacaoArquivo['dadosComplementaresDoTipoDeArquivo'] = 'outro';
          $hashDoComponenteDigital = hash(self::ALGORITMO_HASH_DOCUMENTO, $objInformacaoArquivo['CONTEUDO'], true);
          $objInformacaoArquivo['HASH_CONTEUDO'] = base64_encode($hashDoComponenteDigital);
      } else {
          throw new InfraException("Módulo do Tramita: Componente digital do documento {$strProtocoloDocumentoFormatado} não pode ser localizado.");
      }
    } elseif(in_array($objDocumentoDTO->getStrStaDocumento(), [DocumentoRN::$TD_FORMULARIO_GERADO, DocumentoRN::$TD_FORMULARIO_AUTOMATICO])) {
        $strConteudoAssinatura = null;
        $strConteudoFS = $this->recuperarConteudoComponenteImutavel($objDocumentoDTO);
      if(!empty($strConteudoFS)) {
          $objComponenteDigital = $this->consultarComponenteDigital($objDocumentoDTO->getDblIdDocumento());
          $hashDoComponenteDigitalAnterior = (isset($objComponenteDigital)) ? $objComponenteDigital->getStrHashConteudo() : null;
          $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoFS, true));
        if(isset($hashDoComponenteDigitalAnterior) && $hashDoComponenteDigital == $hashDoComponenteDigitalAnterior) {
          $strConteudoAssinatura = $strConteudoFS;
        }
      }

      if(empty($strConteudoAssinatura)) {
          $objDocumentoDTO2 = new DocumentoDTO();
          $objDocumentoDTO2->setDblIdDocumento($objDocumentoDTO->getDblIdDocumento());
          $objDocumentoDTO2->setObjInfraSessao(SessaoSEI::getInstance());
          $objDocumentoRN = new DocumentoRN();
          $strConteudoAssinatura = $objDocumentoRN->consultarHtmlFormulario($objDocumentoDTO2);

          $objComponenteDigital = $this->consultarComponenteDigital($objDocumentoDTO->getDblIdDocumento());
          $hashDoComponenteDigitalAnterior = (isset($objComponenteDigital)) ? $objComponenteDigital->getStrHashConteudo() : null;

          $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strConteudoAssinatura, true));
        if(isset($hashDoComponenteDigitalAnterior) && $hashDoComponenteDigital <> $hashDoComponenteDigitalAnterior) {
            // Caso 1: Verificar se a diferença de hash foi causada por mudança no fechamento das tags meta
            $strConteudoAssinatura = str_replace(
                '<meta http-equiv="Content-Type" content="text/html; charset=iso-8859-1" />',
                '<meta http-equiv="Content-Type" content="text/html; charset=iso-8859-1">',
                $strConteudoAssinatura
            );
        }
      }

        $objInformacaoArquivo['NOME'] = $strProtocoloDocumentoFormatado . ".html";
        $objInformacaoArquivo['TAMANHO'] = strlen((string) $strConteudoAssinatura);
        $objInformacaoArquivo['MIME_TYPE'] = 'text/html';
        $objInformacaoArquivo['ID_ANEXO'] = null;
        $objInformacaoArquivo['CONTEUDO'] = $strConteudoAssinatura;
        $objInformacaoArquivo['HASH_CONTEUDO'] = $hashDoComponenteDigitalAnterior ?: $hashDoComponenteDigital;
    } else {
        $strStaDocumento = $objDocumentoDTO->getStrStaDocumento();
        throw new InfraException("Módulo do Tramita: Tipo interno do documento não reconhecido pelo módulo de integração com o Tramita.gov.br (StaDocumento: $strStaDocumento)");
    }

      return $objInformacaoArquivo;
  }


    /**
     * Recupera o conteúdo de documento interno imutável armazenado no Filesystem durante o envio de processos para o
     * Tramita.gov.br, garantindo o envio da versão correta enviado originalmente e impedindo erros de hash por conta de
     * mudança na forma dinâmica de recuperação do conteúdo do documento
     *
     * @return str String contendo o conteúdo do documento
     */
  private function recuperarConteudoComponenteImutavel(DocumentoDTO $objDocumentoDTO)
    {

      $strConteudoFS = null;
      $arrComponenteDigital = $this->retornaComponentesImutaveis($objDocumentoDTO);
    if(!empty($arrComponenteDigital)) {
        $objPenAnexoDocumentoRN = new PenAnexoDocumentoRN();
        $objPenAnexoDocumentoDTO = $objPenAnexoDocumentoRN->consultarAnexoModuloPen($arrComponenteDigital[0]->getDblIdAnexoImutavel());
      if ($objPenAnexoDocumentoDTO !== null) {
          $strCaminhoAnexoImutavel = $objPenAnexoDocumentoRN->obterLocalizacaoAnexoModuloPen($objPenAnexoDocumentoDTO);
        if (!file_exists($strCaminhoAnexoImutavel) || !is_readable($strCaminhoAnexoImutavel)) {
            throw new InfraException('Módulo do Tramita: Anexo imutável não encontrado ou sem permissão de leitura no repositório do módulo PEN. IdAnexo: ' . $objPenAnexoDocumentoDTO->getNumIdAnexo());
        }

          $strConteudoFS = file_get_contents($strCaminhoAnexoImutavel);
        if ($strConteudoFS === false) {
            throw new InfraException('Módulo do Tramita: Falha lendo anexo imutável no repositório do módulo PEN. IdAnexo: ' . $objPenAnexoDocumentoDTO->getNumIdAnexo());
        }
      }
    }

      return $strConteudoFS;
  }

  private function obterDadosComplementaresDoTipoDeArquivo($strCaminhoAnexo, $arrPenMimeTypes, $strProtocoloDocumentoFormatado)
    {
      $strDadosComplementaresDoTipoDeArquivo = "";
      $finfo = finfo_open(FILEINFO_MIME_TYPE);
    try {
        $strMimeType = finfo_file($finfo, $strCaminhoAnexo);
      if(array_search($strMimeType, $arrPenMimeTypes) === false) {
        $strDadosComplementaresDoTipoDeArquivo = $strMimeType;
        $strMimeType = 'outro';
      }
    } catch(Exception $e) {
        throw new InfraException("Módulo do Tramita: Erro obtendo informações do anexo do documento {$strProtocoloDocumentoFormatado}", $e);
    }
    finally{
        finfo_close($finfo);
    }

      return [$strDadosComplementaresDoTipoDeArquivo, $strMimeType];
  }

  private function listarDadosArquivos($objDocumentoDTO, $strStaAssociacao)
    {
      $numOrdemComponenteInicial = 1;
      $arrObjInformacaoArquivo = [];
      $arrObjComponentesDigitaisDTO = $this->listarComponentesDigitaisUltimoTramite($objDocumentoDTO);

    if(empty($arrObjComponentesDigitaisDTO)) {
        $arrObjInformacaoArquivo[$numOrdemComponenteInicial] = $this->obterDadosArquivo($objDocumentoDTO, $strStaAssociacao);
    } else {
        $bolMultiplosComponentes = count($arrObjComponentesDigitaisDTO) > 1;
        $this->corrigirNumeroOrdemComponentes($arrObjComponentesDigitaisDTO, $objDocumentoDTO->getStrProtocoloDocumentoFormatado());
      foreach ($arrObjComponentesDigitaisDTO as $objComponentesDigitaisDTO) {
          $numOrdemComponenteDigital = $objComponentesDigitaisDTO->getNumOrdem();
          $arrObjInformacaoArquivo[$numOrdemComponenteDigital] = $this->obterDadosArquivo($objDocumentoDTO, $strStaAssociacao, $bolMultiplosComponentes, $numOrdemComponenteDigital);
      }
    }

      return $arrObjInformacaoArquivo;
  }


  private function listarComponentesDigitaisUltimoTramite($objDocumentoDTO)
    {
      $arrObjComponentesDigitais = null;
      $dblIdProcedimento = $objDocumentoDTO->getDblIdProcedimento();
      $objProcessoEletronicoDTO = new ProcessoEletronicoDTO();
      $objProcessoEletronicoDTO->setDblIdProcedimento($dblIdProcedimento);

      $objProcessoEletronicoRN = new ProcessoEletronicoRN();
      $objUltimoTramiteDTO = $objProcessoEletronicoRN->consultarUltimoTramiteRecebido($objProcessoEletronicoDTO);

    if(!is_null($objUltimoTramiteDTO)) {
        $objComponenteDigitalBD = new ComponenteDigitalBD($this->getObjInfraIBanco());
        $arrObjComponentesDigitais = $objComponenteDigitalBD->listarComponentesDigitaisPeloTramite($objUltimoTramiteDTO->getNumIdTramite(), $objDocumentoDTO->getDblIdDocumento());
    }

      return $arrObjComponentesDigitais;
  }


    /**
     * Método de obtenção do conteúdo do documento interno para envio e cálculo de hash
     *
     * Anteriormente, os documentos enviados para o Barramento de Serviços do PEN continham o link para o número SEI do documento.
     * Este link passou a não ser mais considerado pois é uma informação dinâmica e pertinente apenas quando o documento é visualizado
     * dentro do sistema SEI. Quando o documento é tramitado externamente, este link não possui mais sentido.
     *
     * Para tratar esta transição entre os formatos de documentos, existe o parâmetro $bolFormatoLegado para indicar qual formato deverá
     * ser utilizado na montagem dos metadados para envio.     *
     *
     * @param  Double  $parDblIdDocumento Identificador do documento
     * @param  boolean $bolFormatoLegado  Flag indicando se a forma antiga de recuperação de conteúdo para envio deverá ser utilizada
     * @return String                     Conteúdo completo do documento para envio
     */
  private function obterConteudoInternoAssinatura(DocumentoDTO $objDocumentoDTO, $bolFormatoLegado = false, $bolFormatoLegado3011 = false, $dadosURL = null, $bolSeiVersao4 = false, $bolTarjaLegada402 = false, $bolSiglaSistemaSUPER = false)
    {
      $objConfiguracaoModPEN = ConfiguracaoModPEN::getInstance();
      $arrSiglaOrgaoLegado = $objConfiguracaoModPEN->getValor("PEN", "SiglaOrgaoLegado", false);
      
      $objDocumentoDTO2 = new DocumentoDTO();
      $objDocumentoDTO2->setDblIdDocumento($objDocumentoDTO->getDblIdDocumento());
      $objDocumentoDTO2->retStrCrcAssinatura();
      $objDocumentoDTO2->retStrProtocoloDocumentoFormatado();
      $objDocumentoDTO2->retStrNomeSerie();
      $objDocumentoDTO2->retStrNumero();
      $objDocumentoDTO2->retStrStaProtocoloProtocolo();
      $objDocumentoDTO2->retDblIdDocumento();
      $objDocumentoDTO2->retDblIdProcedimento();

      $objDocumentoRN = new DocumentoRN();
      $objDocumentoDTO2 = $objDocumentoRN->consultarRN0005($objDocumentoDTO2);

      $objProtocoloDTO = new ProtocoloDTO();
      $objProtocoloDTO->retDblIdProtocolo();
      $objProtocoloDTO->retStrStaEstado();
      $objProtocoloDTO->setDblIdProtocolo($objDocumentoDTO->getDblIdDocumento());

      $objProtocoloRN = new ProtocoloRN();
      $objProtocoloDTO = $objProtocoloRN->consultarRN0186($objProtocoloDTO);

      $objRelProtocoloProtocoloDTO = new RelProtocoloProtocoloDTO();
      $objRelProtocoloProtocoloDTO->retNumSequencia();
      $objRelProtocoloProtocoloDTO->setStrStaAssociacao(RelProtocoloProtocoloRN::$TA_DOCUMENTO_MOVIDO);
      $objRelProtocoloProtocoloDTO->setDblIdProtocolo1($objDocumentoDTO2->getDblIdProcedimento());
      $objRelProtocoloProtocoloDTO->setDblIdProtocolo2($objDocumentoDTO2->getDblIdDocumento());
      $objRelProtocoloProtocoloRN = new RelProtocoloProtocoloRN();
      $bolDocumentoMovidoProcesso = $objRelProtocoloProtocoloRN->contarRN0843($objRelProtocoloProtocoloDTO) > 0;

    if( !$bolDocumentoMovidoProcesso && 
          ($objProtocoloDTO->getStrStaEstado() != ProtocoloRN::$TE_DOCUMENTO_CANCELADO)) {
       $objDocumentoDTO2 = new DocumentoDTO();
       $objDocumentoDTO2->setDblIdDocumento($objDocumentoDTO->getDblIdDocumento());
       $objDocumentoDTO2->retStrCrcAssinatura();
       $objDocumentoDTO2->retStrProtocoloDocumentoFormatado();
       $objDocumentoDTO2->retStrNomeSerie();
       $objDocumentoDTO2->retStrNumero();
       $objDocumentoDTO2->retStrStaProtocoloProtocolo();
       $objDocumentoDTO2->retDblIdDocumento();
       $objDocumentoDTO2->retDblIdProcedimento();

       $objDocumentoRN = new DocumentoRN();
       $objDocumentoDTO2 = $objDocumentoRN->consultarRN0005($objDocumentoDTO2);

       $objDocumentoDTO2->setStrCodigoVerificador($objDocumentoDTO2->getStrProtocoloDocumentoFormatado());
       $objDocumentoDTO2 = $objDocumentoRN->obterDocumentoAutenticidade($objDocumentoDTO2);
       $arrObjAssinaturaDTO = $objDocumentoDTO2->getArrObjAssinaturaDTO();
       $bolContemP7s = false;
      foreach ($arrObjAssinaturaDTO as $objAssinaturaDTO) {
        if ($objAssinaturaDTO->getStrP7sBase64() != null) {
          $bolContemP7s = true;
          break;
        }
      }
      if ($bolContemP7s) {
          return $objDocumentoDTO2->getStrConteudoAssinatura();
      }
    }

      $objEditorDTO = new EditorDTO();
      $objEditorDTO->setDblIdDocumento($objDocumentoDTO->getDblIdDocumento());
      $objEditorDTO->setNumIdBaseConhecimento(null);
      $objEditorDTO->setStrSinCabecalho('S');
      $objEditorDTO->setStrSinRodape('S');
      $objEditorDTO->setStrSinIdentificacaoVersao('N');

    if($bolFormatoLegado) {
        $objEditorDTO->setStrSinIdentificacaoVersao('S');
        $objEditorDTO->setStrSinProcessarLinks('S');
    }

    if (InfraUtil::compararVersoes(SEI_VERSAO, ">=", self::VERSAO_CARIMBO_PUBLICACAO_OBRIGATORIO)) {
        $objEditorDTO->setStrSinCarimboPublicacao('N');
    }

      //para o caso de URLs antigos do órgão, ele testa o html com a tarja antiga
      $dados=[
        "parObjEditorDTO" => $objEditorDTO,
        "montarTarja" => $dadosURL==null?false:true,
        "controleURL" => $dadosURL,
        "bolTarjaLegada402" => $bolTarjaLegada402,
        "bolSiglaSistemaSUPER" => $bolSiglaSistemaSUPER
      ];

      $objEditorRN = new EditorRN();

      if($dadosURL!=null && $bolSeiVersao4==false) {
          $objEditorRN = new Editor3011RN();
      }elseif($dadosURL!=null && $bolSeiVersao4==true) {
          $objEditorRN = new EditorSEI4RN();
      }elseif($bolSeiVersao4 && $bolTarjaLegada402) {
          $objEditorRN = new EditorSEI4RN();
      }elseif(!$bolSeiVersao4 && $bolTarjaLegada402) {
          $objEditorRN = new Editor3011RN();
      }elseif($bolFormatoLegado3011) {
          //fix-107. Gerar doc exatamente da forma como estava na v3.0.11
          $objEditorRN = new Editor3011RN();
      }else{
          $dados = $objEditorDTO;
      }
      $bolSessao = SessaoSEI::getInstance()->isBolHabilitada();
      SessaoSEI::getInstance()->setBolHabilitada(false);
      $strResultado = $objEditorRN->consultarHtmlVersao($dados);
      SessaoSEI::getInstance()->setBolHabilitada($bolSessao);
      if(!empty($arrSiglaOrgaoLegado)) {
          $alterarTitle = true;

          //Busca metadados do processo registrado em trâmite anterior
          $objMetadadosProcessoTramiteAnterior = $this->consultarMetadadosPEN($objDocumentoDTO->getDblIdProcedimento());

          //gerar o hash do conteúdo do documento
          $hashDoComponenteDigital = base64_encode(hash(self::ALGORITMO_HASH_DOCUMENTO, $strResultado, true));

        if(!empty($objMetadadosProcessoTramiteAnterior)) {
          foreach($objMetadadosProcessoTramiteAnterior->processo->documento as $documento){
            $strHashConteudo = ProcessoEletronicoRN::getHashFromMetaDados($documento->componenteDigital->hash);
            if($strHashConteudo == $hashDoComponenteDigital) {
                $alterarTitle = false;
            }
          }

          if($alterarTitle && $bolSiglaSistemaSUPER) {
              $pattern = '/<title>SUPER\/'.$arrSiglaOrgaoLegado["atual"].'/';
              $replacement = "<title>SEI/".$arrSiglaOrgaoLegado["antiga"];
              $strResultado = preg_replace($pattern, $replacement, $strResultado);
          }

          if($alterarTitle && !$bolSiglaSistemaSUPER) {
              $pattern = '/<title>SEI\/'.$arrSiglaOrgaoLegado["atual"].'/';
              $replacement = "<title>SEI/".$arrSiglaOrgaoLegado["antiga"];
              $strResultado = preg_replace($pattern, $replacement, $strResultado);
          }
        }
      }

      return $strResultado;
  }


  private function obterTipoDeConteudo($strMimeType)
    {
    if(!isset($strMimeType)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $strMimeType não informado.');
    }

      $resultado = self::TC_TIPO_CONTEUDO_OUTROS;

    if(preg_match(self::REGEX_ARQUIVO_TEXTO, $strMimeType)) {
        $resultado = self::TC_TIPO_CONTEUDO_TEXTO;
    } else if(preg_match(self::REGEX_ARQUIVO_IMAGEM, $strMimeType)) {
        $resultado = self::TC_TIPO_CONTEUDO_IMAGEM;
    } else if(preg_match(self::REGEX_ARQUIVO_AUDIO, $strMimeType)) {
        $resultado = self::TC_TIPO_CONTEUDO_AUDIO;
    } else if(preg_match(self::REGEX_ARQUIVO_VIDEO, $strMimeType)) {
        $resultado = self::TC_TIPO_CONTEUDO_VIDEO;
    }

      return $resultado;
  }

  private function atribuirNumeracaoDocumentoREST($objDocumento, DocumentoDTO $parObjDocumentoDTO)
    {
      $objSerieDTO = $this->consultarSerie($parObjDocumentoDTO->getNumIdSerie());

    if(!isset($objSerieDTO)) {
        throw new InfraException("Tipo de Documento não pode ser localizado. (Código: ".$parObjDocumentoDTO->getNumIdSerie().")");
    }

      $strStaNumeracao = $objSerieDTO->getStrStaNumeracao();

    if ($strStaNumeracao == SerieRN::$TN_SEQUENCIAL_UNIDADE) {
        $objDocumento['identificacao']['numero'] = intval(mb_convert_encoding($parObjDocumentoDTO->getStrNumero(), 'UTF-8', 'ISO-8859-1'));
        $objDocumento['identificacao']['siglaDaUnidadeProdutora'] = mb_convert_encoding($parObjDocumentoDTO->getStrSiglaUnidadeGeradoraProtocolo(), 'UTF-8', 'ISO-8859-1');
        $objDocumento['identificacao']['complemento'] = mb_convert_encoding($this->objProcessoEletronicoRN->reduzirCampoTexto($parObjDocumentoDTO->getStrDescricaoUnidadeGeradoraProtocolo(), 100), 'UTF-8', 'ISO-8859-1');
    } elseif ($strStaNumeracao == SerieRN::$TN_SEQUENCIAL_ORGAO) {
        $objOrgaoDTO = $this->consultarOrgao($parObjDocumentoDTO->getNumIdOrgaoUnidadeGeradoraProtocolo());
        $objDocumento['identificacao']['numero'] = intval(mb_convert_encoding($parObjDocumentoDTO->getStrNumero(), 'UTF-8', 'ISO-8859-1'));
        $objDocumento['identificacao']['siglaDaUnidadeProdutora'] = mb_convert_encoding($objOrgaoDTO->getStrSigla(), 'UTF-8', 'ISO-8859-1');
        $objDocumento['identificacao']['complemento'] = mb_convert_encoding($this->objProcessoEletronicoRN->reduzirCampoTexto($objOrgaoDTO->getStrDescricao(), 100), 'UTF-8', 'ISO-8859-1');
    } elseif ($strStaNumeracao == SerieRN::$TN_SEQUENCIAL_ANUAL_UNIDADE) {
        $objDocumento['identificacao']['siglaDaUnidadeProdutora'] = mb_convert_encoding($parObjDocumentoDTO->getStrSiglaUnidadeGeradoraProtocolo(), 'UTF-8', 'ISO-8859-1');
        $objDocumento['identificacao']['complemento'] = mb_convert_encoding($this->objProcessoEletronicoRN->reduzirCampoTexto($parObjDocumentoDTO->getStrDescricaoUnidadeGeradoraProtocolo(), 100), 'UTF-8', 'ISO-8859-1');
        $objDocumento['identificacao']['numero'] = intval(mb_convert_encoding($parObjDocumentoDTO->getStrNumero(), 'UTF-8', 'ISO-8859-1'));
        $objDocumento['identificacao']['ano'] = substr($parObjDocumentoDTO->getDtaGeracaoProtocolo(), 6, 4);
    } elseif ($strStaNumeracao == SerieRN::$TN_SEQUENCIAL_ANUAL_ORGAO) {
        $objOrgaoDTO = $this->consultarOrgao($parObjDocumentoDTO->getNumIdOrgaoUnidadeGeradoraProtocolo());
        $objDocumento['identificacao']['numero'] = intval(mb_convert_encoding($parObjDocumentoDTO->getStrNumero(), 'UTF-8', 'ISO-8859-1'));
        $objDocumento['identificacao']['siglaDaUnidadeProdutora'] = mb_convert_encoding($objOrgaoDTO->getStrSigla(), 'UTF-8', 'ISO-8859-1');
        $objDocumento['identificacao']['complemento'] = mb_convert_encoding($this->objProcessoEletronicoRN->reduzirCampoTexto($objOrgaoDTO->getStrDescricao(), 100), 'UTF-8', 'ISO-8859-1');
        $objDocumento['identificacao']['ano'] = substr($parObjDocumentoDTO->getDtaGeracaoProtocolo(), 6, 4);
    }
    
      return $objDocumento;
  }

  private function adicionarProcessosApensadosREST($objProcesso, $arrIdProcessoApensado)
    {
    if (isset($arrIdProcessoApensado) && is_array($arrIdProcessoApensado) && count($arrIdProcessoApensado) > 0) {
        $objProcesso['processoApensado'] = [];
  
      foreach ($arrIdProcessoApensado as $idProcedimentoApensado) {
        $objProcesso['processoApensado'][] = $this->construirProcessoREST($idProcedimentoApensado);
      }
    }

      return $objProcesso;
  }

  private function consultarUnidade($numIdUnidade)
    {
    if(!isset($numIdUnidade)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $numIdUnidade não informado.');
    }

      $objUnidadeDTO = new UnidadeDTO();
      $objUnidadeDTO->setNumIdUnidade($numIdUnidade);
      $objUnidadeDTO->setBolExclusaoLogica(false);
      $objUnidadeDTO->retStrDescricao();

      return $this->objUnidadeRN->consultarRN0125($objUnidadeDTO);
  }

  private function consultarSerie($numIdSerie)
    {
    if(!isset($numIdSerie)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $numIdSerie não informado.');
    }

      $objSerieDTO = new SerieDTO();
      $objSerieDTO->setNumIdSerie($numIdSerie);
      $objSerieDTO->setBolExclusaoLogica(false);
      $objSerieDTO->retStrStaNumeracao();

      return $this->objSerieRN->consultarRN0644($objSerieDTO);
  }

  private function consultarOrgao($numIdOrgao)
    {
      $objOrgaoDTO = new OrgaoDTO();
      $objOrgaoDTO->setNumIdOrgao($numIdOrgao);
      $objOrgaoDTO->retStrSigla();
      $objOrgaoDTO->retStrDescricao();
      $objOrgaoDTO->setBolExclusaoLogica(false);

      return $this->objOrgaoRN->consultarRN1352($objOrgaoDTO);
  }

  public function consultarProcedimento($numIdProcedimento)
    {
    if(!isset($numIdProcedimento)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $numIdProcedimento não informado.');
    }

      $objProcedimentoDTO = new ProcedimentoDTO();
      $objProcedimentoDTO->setDblIdProcedimento($numIdProcedimento);
      $objProcedimentoDTO->retStrProtocoloProcedimentoFormatado();
      $objProcedimentoDTO->retStrStaNivelAcessoGlobalProtocolo();
      $objProcedimentoDTO->retStrStaNivelAcessoLocalProtocolo();
      $objProcedimentoDTO->retNumIdUnidadeGeradoraProtocolo();
      $objProcedimentoDTO->retNumIdUsuarioGeradorProtocolo();
      $objProcedimentoDTO->retStrNomeTipoProcedimento();
      $objProcedimentoDTO->retStrDescricaoProtocolo();
      $objProcedimentoDTO->retDtaGeracaoProtocolo();
      $objProcedimentoDTO->retStrStaEstadoProtocolo();
      $objProcedimentoDTO->retDblIdProcedimento();
      $objProcedimentoDTO->retNumIdHipoteseLegalProtocolo();
      $objProcedimentoDTO->retStrProtocoloProcedimentoFormatadoPesquisa();
      $objProcedimentoDTO->retStrNomeTipoPrioridade();

      return $this->objProcedimentoRN->consultarRN0201($objProcedimentoDTO);
  }

  public function listarInteressados($numIdProtocolo)
    {
    if(!isset($numIdProtocolo)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $numIdProtocolo não informado.');
    }

      $objParticipanteDTO = new ParticipanteDTO();
      $objParticipanteDTO->retNumIdContato();
      $objParticipanteDTO->retStrNomeContato();
      $objParticipanteDTO->setDblIdProtocolo($numIdProtocolo);
      $objParticipanteDTO->setStrStaParticipacao(ParticipanteRN::$TP_INTERESSADO);

      return $this->objParticipanteRN->listarRN0189($objParticipanteDTO);
  }

  private function consultarAnexo($dblIdDocumento)
    {
    if(!isset($dblIdDocumento)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $dblIdDocumento não informado.');
    }

      $objAnexoDTO = new AnexoDTO();
      $objAnexoDTO->retNumIdAnexo();
      $objAnexoDTO->retStrNome();
      $objAnexoDTO->retDblIdProtocolo();
      $objAnexoDTO->retDthInclusao();
      $objAnexoDTO->retNumTamanho();
      $objAnexoDTO->retStrProtocoloFormatadoProtocolo();
      $objAnexoDTO->setDblIdProtocolo($dblIdDocumento);

      return $this->objAnexoRN->consultarRN0736($objAnexoDTO);
  }

  private function consultarUsuario($numIdUsuario)
    {
    if(!isset($numIdUsuario)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $numIdUsuario não informado.');
    }

      $objUsuarioDTO = new UsuarioDTO();
      $objUsuarioDTO->setNumIdUsuario($numIdUsuario);
      $objUsuarioDTO->setBolExclusaoLogica(false);
      $objUsuarioDTO->retStrNome();
      $objUsuarioDTO->retDblCpfContato();

      return $this->objUsuarioRN->consultarRN0489($objUsuarioDTO);
  }

    /**
     * Recupera a lista de documentos do processo, mantendo sua ordem conforme definida pelo usuário após reordenações e
     * movimentações de documentos
     *
     * Esta função basicamente aplica a desestruturação do retorno da função listarDocumentosRelacionados para obter somente
     * as instãncias dos objetos DocumentoDTO
     *
     * @param  num $idProcedimento
     * @return array
     */
  public function listarDocumentos($idProcedimento)
    {
      return array_map(
          function ($item) {
              return $item["Documento"];
          },
          $this->listarDocumentosRelacionados($idProcedimento)
      );
  }


  public function listarDocumentosRelacionados($idProcedimento, $idDblDocumentoFiltro = null)
    {
    if(!isset($idProcedimento)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $idProcedimento não informado.');
    }

      $arrObjDocumentoDTO = [];
      $arrAssociacaoDocumentos = $this->objProcessoEletronicoRN->listarAssociacoesDocumentos($idProcedimento);
      $arrIdDocumentos = array_map(
          function ($item) {
              return $item["IdProtocolo"];
          }, $arrAssociacaoDocumentos
      );

    if(!empty($arrIdDocumentos)) {
        $objDocumentoDTO = new DocumentoDTO();
        $objDocumentoDTO->retStrDescricaoUnidadeGeradoraProtocolo();
        $objDocumentoDTO->retNumIdOrgaoUnidadeGeradoraProtocolo();
        $objDocumentoDTO->retStrProtocoloProcedimentoFormatado();
        $objDocumentoDTO->retStrSiglaUnidadeGeradoraProtocolo();
        $objDocumentoDTO->retStrStaNivelAcessoLocalProtocolo();
        $objDocumentoDTO->retStrProtocoloDocumentoFormatado();
        $objDocumentoDTO->retNumIdUsuarioGeradorProtocolo();
        $objDocumentoDTO->retStrStaProtocoloProtocolo();
        $objDocumentoDTO->retNumIdUnidadeResponsavel();
        $objDocumentoDTO->retStrStaEstadoProtocolo();
        $objDocumentoDTO->retStrDescricaoProtocolo();
        $objDocumentoDTO->retStrConteudoAssinatura();
        $objDocumentoDTO->retDtaGeracaoProtocolo();
        $objDocumentoDTO->retDblIdProcedimento();
        $objDocumentoDTO->retDblIdDocumento();
        $objDocumentoDTO->retStrNomeSerie();
        $objDocumentoDTO->retNumIdSerie();
        $objDocumentoDTO->retStrNumero();
      $objDocumentoDTO->retStrNomeArvore();
        $objDocumentoDTO->retNumIdTipoConferencia();
        $objDocumentoDTO->retStrDescricaoTipoConferencia();
        $objDocumentoDTO->retStrStaDocumento();
        $objDocumentoDTO->retNumIdHipoteseLegalProtocolo();
        $objDocumentoDTO->setDblIdDocumento($arrIdDocumentos, InfraDTO::$OPER_IN);

        $arrObjDocumentoDTOBanco = $this->objDocumentoRN->listarRN0008($objDocumentoDTO);
        $arrObjDocumentoDTOIndexado = InfraArray::indexarArrInfraDTO($arrObjDocumentoDTOBanco, 'IdDocumento');

        //Mantem ordenação definida pelo usuário, indicando qual a sua associação com o processo
        $arrObjDocumentoDTO = [];
      foreach($arrAssociacaoDocumentos as $objAssociacaoDocumento){
        $dblIdDocumento = $objAssociacaoDocumento["IdProtocolo"];
        $bolIdDocumentoExiste = array_key_exists($dblIdDocumento, $arrObjDocumentoDTOIndexado) && isset($arrObjDocumentoDTOIndexado[$dblIdDocumento]);
        $bolIdDocumentoFiltrado = is_null($idDblDocumentoFiltro) || ($dblIdDocumento == $idDblDocumentoFiltro);

        if ($bolIdDocumentoExiste && $bolIdDocumentoFiltrado) {
            $arrObjDocumentoDTO[] = ["Documento" => $arrObjDocumentoDTOIndexado[$dblIdDocumento], "StaAssociacao" => $objAssociacaoDocumento["StaAssociacao"]];
        }
      }
    }

      return $arrObjDocumentoDTO;
  }

    /**
     * Retorna o nome do documento no PEN
     *
     * @param  int
     * @return string
     */
  private function consultarNomeDocumentoPEN(DocumentoDTO $objDocumentoDTO)
    {

      $objMapDTO = new PenRelTipoDocMapEnviadoDTO(true);
      $objMapDTO->setNumMaxRegistrosRetorno(1);
      $objMapDTO->setNumIdSerie($objDocumentoDTO->getNumIdSerie());
      $objMapDTO->retStrNomeSerie();

      $objMapBD = new GenericoBD($this->getObjInfraIBanco());
      $objMapDTO = $objMapBD->consultar($objMapDTO);

    if(empty($objMapDTO)) {
        $strNome = '[ref '.$objDocumentoDTO->getStrNomeSerie().']';
    }
    else {
        $strNome = $objMapDTO->getStrNomeSerie();

    }

      return $strNome;
  }

  // TODO: Diminuir complexidade deste método, extraindo parte de sua lógica para métodos auxiliares
  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded
  public function enviarComponentesDigitais($strNumeroRegistro, $numIdTramite, $strProtocolo, $bolSinProcessamentoEmBloco = false, $bolReproducaoUltimoTramite = false, $semBarraProgresso = false)
    {
    if (!isset($strNumeroRegistro)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $strNumeroRegistro não informado.');
    }

    if (!isset($numIdTramite)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $numIdTramite não informado.');
    }

    if (!isset($strProtocolo)) {
        throw new InfraException('Módulo do Tramita: Parâmetro $strProtocolo não informado.');
    }

      //Obter dados dos componetes digitais
      $objComponenteDigitalBD = new ComponenteDigitalBD($this->getObjInfraIBanco());
      $objComponenteDigitalDTO = new ComponenteDigitalDTO();
      $objComponenteDigitalDTO->setStrNumeroRegistro($strNumeroRegistro);
      $objComponenteDigitalDTO->setNumIdTramite($numIdTramite);
      $objComponenteDigitalDTO->setStrSinEnviar("S");
      $objComponenteDigitalDTO->retDblIdDocumento();
      $objComponenteDigitalDTO->retNumTicketEnvioComponentes();
      $objComponenteDigitalDTO->retStrProtocoloDocumentoFormatado();
      $objComponenteDigitalDTO->retStrHashConteudo();
      $objComponenteDigitalDTO->retStrProtocolo();
      $objComponenteDigitalDTO->retNumOrdem();
      $objComponenteDigitalDTO->retStrNome();
      $objComponenteDigitalDTO->retDblIdProcedimento();
      $objComponenteDigitalDTO->setOrdNumOrdem(InfraDTO::$TIPO_ORDENACAO_ASC);
      $objComponenteDigitalDTO->setOrdNumOrdemDocumento(InfraDTO::$TIPO_ORDENACAO_ASC);

      $arrComponentesDigitaisDTOBanco = $objComponenteDigitalBD->listar($objComponenteDigitalDTO);
    if (!empty($arrComponentesDigitaisDTOBanco)) {
        $arrComponentesDigitaisIndexadosDTO = InfraArray::indexarArrInfraDTO($arrComponentesDigitaisDTOBanco, "IdDocumento", true);

        //Construir objeto Componentes digitais
        $arrHashComponentesEnviados = [];

      foreach ($arrComponentesDigitaisIndexadosDTO as $arrComponentesDigitaisDTO) {
          $bolMultiplosComponentes = count($arrComponentesDigitaisDTO) > 1;
          $this->corrigirNumeroOrdemComponentes($arrComponentesDigitaisDTO, $arrComponentesDigitaisDTO[0]->getStrProtocoloDocumentoFormatado());
        foreach ($arrComponentesDigitaisDTO as $objComponenteDigitalDTO) {

          if(!$bolSinProcessamentoEmBloco) { 
            if ($semBarraProgresso == false) {
              $this->barraProgresso->setStrRotulo(sprintf(ProcessoEletronicoINT::TEE_EXPEDICAO_ETAPA_DOCUMENTO, $objComponenteDigitalDTO->getStrProtocoloDocumentoFormatado()));
            }
          }else{
                  $this->gravarLogDebug(sprintf(ProcessoEletronicoINT::TEE_EXPEDICAO_ETAPA_DOCUMENTO, $objComponenteDigitalDTO->getStrProtocoloDocumentoFormatado()), 2);
          }

                $dadosDoComponenteDigital = new stdClass();
                $dadosDoComponenteDigital->ticketParaEnvioDeComponentesDigitais = $objComponenteDigitalDTO->getNumTicketEnvioComponentes();

              //Processos apensados. Mesmo erro relatado com dois arquivos iguais em docs diferentes no mesmo processo
                $dadosDoComponenteDigital->protocolo = $objComponenteDigitalDTO->getStrProtocolo();
                $dadosDoComponenteDigital->hashDoComponenteDigital = $objComponenteDigitalDTO->getStrHashConteudo();

                $arrObjDocumentoDTOAssociacao = $this->listarDocumentosRelacionados($objComponenteDigitalDTO->getDblIdProcedimento(), $objComponenteDigitalDTO->getDblIdDocumento());
                $objDocumentoDTO = null;
                $strStaAssociacao = null;
          foreach ($arrObjDocumentoDTOAssociacao as $objDocumentoDTOAssociacao) {
            $strStaAssociacao = $objDocumentoDTOAssociacao['StaAssociacao'];
            if($strStaAssociacao != RelProtocoloProtocoloRN::$TA_DOCUMENTO_MOVIDO) {
                        $objDocumentoDTO = $objDocumentoDTOAssociacao['Documento'];
            }
          }
                $strNomeDocumento = $this->consultarNomeDocumentoPEN($objDocumentoDTO);

              //Verifica se existe o objeto anexoDTO para recuperar informações do arquivo
                $nrTamanhoArquivoMb = 0;
                $nrTamanhoBytesArquivo = 0;
                $nrTamanhoMegasMaximo = ProcessoEletronicoRN::obterTamanhoBlocoTransferencia();
                $nrTamanhoBytesMaximo = ($nrTamanhoMegasMaximo * 1024 ** 2); //Qtd de MB definido como parametro

          try {
          //Verifica se o arquivo é maior que o tamanho máximo definido para envio, se for, realiza o particionamento do arquivo
            if(!in_array($objComponenteDigitalDTO->getStrHashConteudo(), $arrHashComponentesEnviados)) {
              if($objDocumentoDTO->getStrStaProtocoloProtocolo() == ProtocoloRN::$TP_DOCUMENTO_RECEBIDO) {
                $objAnexoDTO = $this->consultarAnexo($objDocumentoDTO->getDblIdDocumento());
                if(!$objAnexoDTO) {
                            $strProtocoloDocumento = $objDocumentoDTO->getStrProtocoloDocumentoFormatado();
                            throw new InfraException("Módulo do Tramita: Anexo do documento $strProtocoloDocumento não pode ser localizado.");
                }

                  $strCaminhoAnexoTemporario = null;
                if($bolMultiplosComponentes) {
                            $numOrdemComponenteDigital = $objComponenteDigitalDTO->getNumOrdem();
                            $strCaminhoAnexoCompactado = $this->objAnexoRN->obterLocalizacao($objAnexoDTO);
                            [$strCaminhoAnexoTemporario, ] = ProcessoEletronicoRN::descompactarComponenteDigital($strCaminhoAnexoCompactado, $numOrdemComponenteDigital);
                            $strCaminhoAnexo = $strCaminhoAnexoTemporario;
                } else {
                          $strCaminhoAnexo = $this->objAnexoRN->obterLocalizacao($objAnexoDTO);
                }

                                $nrTamanhoBytesArquivo = filesize($strCaminhoAnexo); //Tamanho total do arquivo
                                $nrTamanhoArquivoMb = ($nrTamanhoBytesArquivo / 1024 ** 2);

                        //Método que irá particionar o arquivo em partes para realizar o envio
                                $this->particionarComponenteDigitalParaEnvio(
                                    $strCaminhoAnexo, $dadosDoComponenteDigital, $nrTamanhoArquivoMb, $nrTamanhoMegasMaximo,
                                    $nrTamanhoBytesMaximo, $bolSinProcessamentoEmBloco, $bolReproducaoUltimoTramite
                      );

                          //Finalizar o envio das partes do componente digital
                          $parametros = new stdClass();
                          $parametros->dadosDoTerminoDeEnvioDePartes = $dadosDoComponenteDigital;
                          $this->objProcessoEletronicoRN->sinalizarTerminoDeEnvioDasPartesDoComponente($parametros);

                if(file_exists($strCaminhoAnexoTemporario)) {
                  try {
                              unlink(DIR_SEI_TEMP . "/" . basename((string) $strCaminhoAnexoTemporario));
                  } catch (Exception $e) {
                                        LogSEI::getInstance()->gravar($e, InfraLog::$ERRO);
                  }
                }
              } else {
                $objDadosArquivo = $this->obterDadosArquivo($objDocumentoDTO, $strStaAssociacao);
                $dados=[
                "objDocumentoDTO"=>$objDocumentoDTO,
                "objDadosArquivo"=>$objDadosArquivo,
                "dadosDoComponenteDigital"=>$dadosDoComponenteDigital,
                "idProcedimentoPrincipal"=>$objComponenteDigitalDTO->getDblIdProcedimento()
                          ];

                          $this->salvarAnexoImutavel($dados);
                          $dadosDoComponenteDigital->conteudoDoComponenteDigital = $objDadosArquivo['CONTEUDO'];

                          $parametros = new stdClass();
                          $parametros->dadosDoComponenteDigital = $dadosDoComponenteDigital;
                          $this->objProcessoEletronicoRN->enviarComponenteDigital($parametros);

                if(!$bolSinProcessamentoEmBloco && !$bolReproducaoUltimoTramite && !$semBarraProgresso) {
                  $this->barraProgresso->mover($this->contadorDaBarraDeProgresso);
                  $this->contadorDaBarraDeProgresso++;
                }
              }

                        $arrHashComponentesEnviados[] = $objComponenteDigitalDTO->getStrHashConteudo();
              if ($bolReproducaoUltimoTramite) {
                $this->objProcedimentoAndamentoRN->setOpts($strNumeroRegistro, $numIdTramite, ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_EXPEDIDO), $objComponenteDigitalDTO->getDblIdProcedimento());
                $this->objProcedimentoAndamentoRN->cadastrar(
                    ProcedimentoAndamentoDTO::criarAndamento(sprintf('Executando reprodução de último trâmite %s %s', $strNomeDocumento,
                    $objComponenteDigitalDTO->getStrProtocoloDocumentoFormatado()), 'S')
                );
              } else {
                //Bloquear documento para atualização, já que ele foi visualizado
                $this->objDocumentoRN->bloquearConteudo($objDocumentoDTO);
                $this->objProcedimentoAndamentoRN->cadastrar(
                    ProcedimentoAndamentoDTO::criarAndamento(sprintf('Enviando %s %s', $strNomeDocumento,
                    $objComponenteDigitalDTO->getStrProtocoloDocumentoFormatado()), 'S')
                );
              }
            }
          } catch (\Exception $e) {
              $strProtocoloDocumento = $objComponenteDigitalDTO->getStrProtocoloDocumentoFormatado();
            if ($bolReproducaoUltimoTramite) {
              $this->objProcedimentoAndamentoRN->setOpts($strNumeroRegistro, $numIdTramite, ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_EXPEDIDO), $objComponenteDigitalDTO->getDblIdProcedimento());
            }
              $this->objProcedimentoAndamentoRN->cadastrar(ProcedimentoAndamentoDTO::criarAndamento(sprintf('Enviando %s %s', $strNomeDocumento, $strProtocoloDocumento), 'N'));
              throw new InfraException("Módulo do Tramita: Erro processando envio do componentes digitais do documento $strProtocoloDocumento", $e);
          }
        }
      }
    }
  }

  public function enviarComponentesDigitaisSincronizar($strNumeroRegistro, $numIdTramite, $strProtocolo)
  {
    if (!isset($strNumeroRegistro)) {
      throw new InfraException('Módulo do Tramita: Parâmetro $strNumeroRegistro não informado.');
    }

    if (!isset($numIdTramite)) {
      throw new InfraException('Módulo do Tramita: Parâmetro $numIdTramite não informado.');
    }

    if (!isset($strProtocolo)) {
      throw new InfraException('Módulo do Tramita: Parâmetro $strProtocolo não informado.');
    }

    //Obter dados dos componetes digitais
    $objComponenteDigitalBD = new ComponenteDigitalBD($this->getObjInfraIBanco());
    $objComponenteDigitalDTO = new ComponenteDigitalDTO();
    $objComponenteDigitalDTO->setStrNumeroRegistro($strNumeroRegistro);
    $objComponenteDigitalDTO->setNumIdTramite($numIdTramite);
    $objComponenteDigitalDTO->setStrSinEnviar("S");
    $objComponenteDigitalDTO->retDblIdDocumento();
    $objComponenteDigitalDTO->retNumTicketEnvioComponentes();
    $objComponenteDigitalDTO->retStrProtocoloDocumentoFormatado();
    $objComponenteDigitalDTO->retStrHashConteudo();
    $objComponenteDigitalDTO->retStrProtocolo();
    $objComponenteDigitalDTO->retNumOrdem();
    $objComponenteDigitalDTO->retStrNome();
    $objComponenteDigitalDTO->retDblIdProcedimento();
    $objComponenteDigitalDTO->setOrdNumOrdem(InfraDTO::$TIPO_ORDENACAO_ASC);
    $objComponenteDigitalDTO->setOrdNumOrdemDocumento(InfraDTO::$TIPO_ORDENACAO_ASC);

    $arrComponentesDigitaisDTOBanco = $objComponenteDigitalBD->listar($objComponenteDigitalDTO);
    if (!empty($arrComponentesDigitaisDTOBanco)) {
      $arrComponentesDigitaisIndexadosDTO = InfraArray::indexarArrInfraDTO($arrComponentesDigitaisDTOBanco, "IdDocumento", true);

      //Construir objeto Componentes digitais
      $arrHashComponentesEnviados = [];

      foreach ($arrComponentesDigitaisIndexadosDTO as $arrComponentesDigitaisDTO) {
        $bolMultiplosComponentes = count($arrComponentesDigitaisDTO) > 1;
        $this->corrigirNumeroOrdemComponentes($arrComponentesDigitaisDTO, $arrComponentesDigitaisDTO[0]->getStrProtocoloDocumentoFormatado());
        foreach ($arrComponentesDigitaisDTO as $objComponenteDigitalDTO) {
          $dadosDoComponenteDigital = new stdClass();
          $dadosDoComponenteDigital->ticketParaEnvioDeComponentesDigitais = $objComponenteDigitalDTO->getNumTicketEnvioComponentes();

          //Processos apensados. Mesmo erro relatado com dois arquivos iguais em docs diferentes no mesmo processo
          $dadosDoComponenteDigital->protocolo = $objComponenteDigitalDTO->getStrProtocolo();
          $dadosDoComponenteDigital->hashDoComponenteDigital = $objComponenteDigitalDTO->getStrHashConteudo();

          $arrObjDocumentoDTOAssociacao = $this->listarDocumentosRelacionados($objComponenteDigitalDTO->getDblIdProcedimento(), $objComponenteDigitalDTO->getDblIdDocumento());
          $objDocumentoDTO = null;
          $strStaAssociacao = null;
          foreach ($arrObjDocumentoDTOAssociacao as $objDocumentoDTOAssociacao) {
            $strStaAssociacao = $objDocumentoDTOAssociacao['StaAssociacao'];
            if ($strStaAssociacao != RelProtocoloProtocoloRN::$TA_DOCUMENTO_MOVIDO) {
              $objDocumentoDTO = $objDocumentoDTOAssociacao['Documento'];
            }
          }
          $strNomeDocumento = $this->consultarNomeDocumentoPEN($objDocumentoDTO);

          //Verifica se existe o objeto anexoDTO para recuperar informações do arquivo
          $nrTamanhoArquivoMb = 0;
          $nrTamanhoBytesArquivo = 0;
          $nrTamanhoMegasMaximo = ProcessoEletronicoRN::obterTamanhoBlocoTransferencia();
          $nrTamanhoBytesMaximo = ($nrTamanhoMegasMaximo * 1024 ** 2); //Qtd de MB definido como parametro

          try {
            //Verifica se o arquivo é maior que o tamanho máximo definido para envio, se for, realiza o particionamento do arquivo
            if (!in_array($objComponenteDigitalDTO->getStrHashConteudo(), $arrHashComponentesEnviados)) {
              if ($objDocumentoDTO->getStrStaProtocoloProtocolo() == ProtocoloRN::$TP_DOCUMENTO_RECEBIDO) {
                $objAnexoDTO = $this->consultarAnexo($objDocumentoDTO->getDblIdDocumento());
                if (!$objAnexoDTO) {
                  $strProtocoloDocumento = $objDocumentoDTO->getStrProtocoloDocumentoFormatado();
                  throw new InfraException("Módulo do Tramita: Anexo do documento $strProtocoloDocumento não pode ser localizado.");
                }

                $strCaminhoAnexoTemporario = null;
                if ($bolMultiplosComponentes) {
                  $numOrdemComponenteDigital = $objComponenteDigitalDTO->getNumOrdem();
                  $strCaminhoAnexoCompactado = $this->objAnexoRN->obterLocalizacao($objAnexoDTO);
                  [$strCaminhoAnexoTemporario,] = ProcessoEletronicoRN::descompactarComponenteDigital($strCaminhoAnexoCompactado, $numOrdemComponenteDigital);
                  $strCaminhoAnexo = $strCaminhoAnexoTemporario;
                } else {
                  $strCaminhoAnexo = $this->objAnexoRN->obterLocalizacao($objAnexoDTO);
                }

                $nrTamanhoBytesArquivo = filesize($strCaminhoAnexo); //Tamanho total do arquivo
                $nrTamanhoArquivoMb = ($nrTamanhoBytesArquivo / 1024 ** 2);

                //Método que irá particionar o arquivo em partes para realizar o envio
                $this->particionarComponenteDigitalParaEnvio(
                  $strCaminhoAnexo,
                  $dadosDoComponenteDigital,
                  $nrTamanhoArquivoMb,
                  $nrTamanhoMegasMaximo,
                  $nrTamanhoBytesMaximo,
                  false,
                  false
                );

                //Finalizar o envio das partes do componente digital
                $parametros = new stdClass();
                $parametros->dadosDoTerminoDeEnvioDePartes = $dadosDoComponenteDigital;
                $this->objProcessoEletronicoRN->sinalizarTerminoDeEnvioDasPartesDoComponente($parametros);

                if (file_exists($strCaminhoAnexoTemporario)) {
                  try {
                    unlink(DIR_SEI_TEMP . "/" . basename((string) $strCaminhoAnexoTemporario));
                  } catch (Exception $e) {
                    LogSEI::getInstance()->gravar($e, InfraLog::$ERRO);
                  }
                }
              } else {
                $objDadosArquivo = $this->obterDadosArquivo($objDocumentoDTO, $strStaAssociacao);
                $dados = [
                  "objDocumentoDTO" => $objDocumentoDTO,
                  "objDadosArquivo" => $objDadosArquivo,
                  "dadosDoComponenteDigital" => $dadosDoComponenteDigital,
                  "idProcedimentoPrincipal" => $objComponenteDigitalDTO->getDblIdProcedimento()
                ];

                $this->salvarAnexoImutavel($dados);
                $dadosDoComponenteDigital->conteudoDoComponenteDigital = $objDadosArquivo['CONTEUDO'];

                $parametros = new stdClass();
                $parametros->dadosDoComponenteDigital = $dadosDoComponenteDigital;
                $this->objProcessoEletronicoRN->enviarComponenteDigital($parametros);
              }

              $arrHashComponentesEnviados[] = $objComponenteDigitalDTO->getStrHashConteudo();
              //Bloquear documento para atualização, já que ele foi visualizado
              $this->objDocumentoRN->bloquearConteudo($objDocumentoDTO);
              $this->objProcedimentoAndamentoRN->cadastrar(
                ProcedimentoAndamentoDTO::criarAndamento(sprintf(
                  'Enviando %s %s',
                  $strNomeDocumento,
                  $objComponenteDigitalDTO->getStrProtocoloDocumentoFormatado()
                ), 'S')
              );
            }
          } catch (\Exception $e) {
            $strProtocoloDocumento = $objComponenteDigitalDTO->getStrProtocoloDocumentoFormatado();
            $this->objProcedimentoAndamentoRN->cadastrar(ProcedimentoAndamentoDTO::criarAndamento(sprintf('Enviando %s %s', $strNomeDocumento, $strProtocoloDocumento), 'N'));
            throw new InfraException("Módulo do Tramita: Erro processando envio do componentes digitais do documento $strProtocoloDocumento", $e);
          }
        }
      }
    }
  }

  protected function retornaComponentesImutaveisControlado($objDocumentoDTO)
    {

      $objComponenteDigitalDTO = new ComponenteDigitalDTO();
      $objComponenteDigitalDTO->setDblIdDocumento($objDocumentoDTO->getDblIdDocumento());
      $objComponenteDigitalDTO->setDblIdAnexoImutavel(null, InfraDTO::$OPER_DIFERENTE);
      $objComponenteDigitalDTO->setStrTarjaLegada("N");
      $objComponenteDigitalDTO->retTodos();

      $objComponenteDigitalBD = new ComponenteDigitalBD($this->getObjInfraIBanco());

      return $objComponenteDigitalBD->listar($objComponenteDigitalDTO);


  }


  protected function salvarAnexoImutavelControlado($dados)
    {

    try{

        $objDocumentoDTO=$dados["objDocumentoDTO"];
        $objDadosArquivo=$dados["objDadosArquivo"];
        $dadosDoComponenteDigital=$dados["dadosDoComponenteDigital"];
        $idProcedimentoPrincipal=$dados["idProcedimentoPrincipal"];


        $arrComponenteDigital=$this->retornaComponentesImutaveis($objDocumentoDTO);

      if(empty($arrComponenteDigital)) {

        $objAnexoRN = new AnexoRN();

        $strConteudoAssinatura=$objDadosArquivo['CONTEUDO'];
        $strNomeArquivoUploadHtml = $objAnexoRN->gerarNomeArquivoTemporario();

        if (file_put_contents(DIR_SEI_TEMP.'/'.$strNomeArquivoUploadHtml, $strConteudoAssinatura) === false) {
            throw new InfraException('Módulo do Tramita: Erro criando arquivo html temporário para envio do e-mail.');
        }

        $objPenAnexoDocumentoDTO = new PenAnexoDocumentoDTO();
        $objPenAnexoDocumentoDTO->setNumIdAnexo($strNomeArquivoUploadHtml);
        $objPenAnexoDocumentoDTO->setDblIdProtocolo($objDocumentoDTO->getDblIdDocumento());
        $objPenAnexoDocumentoDTO->setDthInclusao(InfraData::getStrDataHoraAtual());
        $objPenAnexoDocumentoDTO->setNumTamanho(filesize(DIR_SEI_TEMP.'/'.$strNomeArquivoUploadHtml));
        $objPenAnexoDocumentoDTO->setNumIdUsuario(SessaoSEI::getInstance()->getNumIdUsuario());
        $objPenAnexoDocumentoDTO->setStrNome($objDocumentoDTO->getStrProtocoloDocumentoFormatado() . ".html");
        $objPenAnexoDocumentoDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
        $objPenAnexoDocumentoDTO->setStrSinAtivo("S");
        
        $objPenAnexoDocumentoRN = new PenAnexoDocumentoRN();
        $objPenAnexoDocumentoDTO = $objPenAnexoDocumentoRN->cadastrarAnexoModuloPen($objPenAnexoDocumentoDTO);

        $objProcessoEletronicoDTO = new ProcessoEletronicoDTO();
        $objProcessoEletronicoDTO->setDblIdProcedimento($idProcedimentoPrincipal);

        $objTramiteBD = new TramiteBD($this->getObjInfraIBanco());
        $objTramiteDTO=$objTramiteBD->consultarUltimoTramite($objProcessoEletronicoDTO, ProcessoEletronicoRN::$STA_TIPO_TRAMITE_ENVIO);

        $objComponenteDigitalDTO = new ComponenteDigitalDTO();
        $objComponenteDigitalDTO->setDblIdDocumento($objDocumentoDTO->getDblIdDocumento());
        $objComponenteDigitalDTO->setNumIdTramite($objTramiteDTO->getNumIdTramite());
        $objComponenteDigitalDTO->retTodos();

        $objComponenteDigitalBD = new ComponenteDigitalBD($this->getObjInfraIBanco());
        $objComponenteDigitalDTO=$objComponenteDigitalBD->consultar($objComponenteDigitalDTO);

        $objComponenteDigitalDTO->setDblIdAnexoImutavel($objPenAnexoDocumentoDTO->getNumIdAnexo());
        $objComponenteDigitalDTO->setDblIdProcedimento($objComponenteDigitalDTO->getDblIdProcedimento());
        $objComponenteDigitalDTO->setStrNumeroRegistro($objComponenteDigitalDTO->getStrNumeroRegistro());
        $objComponenteDigitalDTO=$objComponenteDigitalBD->alterar($objComponenteDigitalDTO);
      }
    }catch(Exception $e){
        throw new InfraException("Módulo do Tramita: Erro salvando anexo imutável", $e);
    }
  }



  private function corrigirNumeroOrdemComponentes($arrComponentesDigitaisDTO, $strProtocoloDocumento)
    {
      $arrOrdensComponentes = InfraArray::converterArrInfraDTO($arrComponentesDigitaisDTO, "Ordem");
    if(min($arrOrdensComponentes) <= 0) {
      foreach ($arrComponentesDigitaisDTO as $objComponentesDigitaisDTO) {
        $numOrdemCorrigido = $objComponentesDigitaisDTO->getNumOrdem() + 1;
        $objComponentesDigitaisDTO->setNumOrdem($numOrdemCorrigido);
      }
    }

      $arrOrdensAtualizadas = InfraArray::converterArrInfraDTO($arrComponentesDigitaisDTO, "Ordem");
    if(count($arrOrdensAtualizadas) != count(array_unique($arrOrdensAtualizadas))) {
        throw new InfraException("Falha identificada na definição da ordem dos componentes digitais do documento $strProtocoloDocumento");
    }
  }


  protected function validarParametrosExpedicao(InfraException $objInfraException, ExpedirProcedimentoDTO $objExpedirProcedimentoDTO)
    {
    if(!isset($objExpedirProcedimentoDTO)) {
        $objInfraException->adicionarValidacao('Parâmetro $objExpedirProcedimentoDTO não informado.');
    }      

      //TODO: Validar se repositrio de origem foi informado
    if (InfraString::isBolVazia($objExpedirProcedimentoDTO->getNumIdRepositorioOrigem())) {
        $objInfraException->adicionarValidacao('Identificação do repositório de estruturas da unidade atual não informado. ID do processo: '.$objExpedirProcedimentoDTO->getDblIdProcedimento().". ");
    }

      //TODO: Validar se unidade de origem foi informado
    if (InfraString::isBolVazia($objExpedirProcedimentoDTO->getNumIdUnidadeOrigem())) {
        $objInfraException->adicionarValidacao('Identificação da unidade atual no repositório de estruturas organizacionais não informado. ID do processo: '.$objExpedirProcedimentoDTO->getDblIdProcedimento().". ");
    }

      //TODO: Validar se repositrio foi devidamente informado
    if (InfraString::isBolVazia($objExpedirProcedimentoDTO->getNumIdRepositorioDestino())) {
        $objInfraException->adicionarValidacao('Repositório de estruturas organizacionais não informado. ID do processo: '.$objExpedirProcedimentoDTO->getDblIdProcedimento().". ");
    }

      //TODO: Validar se unidade foi devidamente informada
    if (InfraString::isBolVazia($objExpedirProcedimentoDTO->getNumIdUnidadeDestino())) {
        $objInfraException->adicionarValidacao('Unidade de destino não informado. ID do processo: '.$objExpedirProcedimentoDTO->getDblIdProcedimento().". ");
    }

      $this->validarDestinoOrgaoRemetente(
          $objInfraException,
          $objExpedirProcedimentoDTO->getNumIdRepositorioOrigem(),
          $objExpedirProcedimentoDTO->getNumIdUnidadeOrigem(),
          $objExpedirProcedimentoDTO->getNumIdRepositorioDestino(),
          $objExpedirProcedimentoDTO->getNumIdUnidadeDestino()
      );

      //TODO: Validar se motivo de urgncia foi devidamente informado, caso expedio urgente
    if ($objExpedirProcedimentoDTO->getBolSinUrgente() && InfraString::isBolVazia($objExpedirProcedimentoDTO->getNumIdMotivoUrgencia())) {
        $objInfraException->adicionarValidacao('Motivo de urgência não informado. ID do processo: '.$objExpedirProcedimentoDTO->getDblIdProcedimento().". ");
    }

      $numIdProcedimento = $objExpedirProcedimentoDTO->getDblIdProcedimento();
    if (!InfraString::isBolVazia($numIdProcedimento) &&
        !InfraString::isBolVazia($objExpedirProcedimentoDTO->getNumIdRepositorioDestino()) &&
        !InfraString::isBolVazia($objExpedirProcedimentoDTO->getNumIdUnidadeDestino()) &&
        $this->objProcessoEletronicoRN->validarProcessoMultiplosOrgaos($numIdProcedimento)) {

        $objEnvioParcialRN = new PenRestricaoEnvioComponentesDigitaisRN();

        // Sem 'S': validarProcessoMultiplosOrgaos() so e verdadeiro no orgao de
        // DESTINO, entao aqui quem expede e o destinatario devolvendo. A unidade
        // de origem nunca esta no array EnvioMultiplosOrgaos, que lista quem
        // recebe. Mesmo criterio da tela pen_procedimento_expedir.php.
      if (!$objEnvioParcialRN->possuiMapeamentoEnvioParcialAtivoMultiplosOrgaos(
          $objExpedirProcedimentoDTO->getNumIdRepositorioDestino(),
          $objExpedirProcedimentoDTO->getNumIdUnidadeDestino()
      )) {
          $strNomeUnidadeDestino = $objExpedirProcedimentoDTO->getStrUnidadeDestino();
          $strComplementoUnidade = InfraString::isBolVazia($strNomeUnidadeDestino) ? '' : ' <b>'.$strNomeUnidadeDestino.'</b>';
          $objInfraException->adicionarValidacao(
              'O processo <b>'
              .$numIdProcedimento
              .'</b>, compartilhado com múltiplos órgãos, não pode ser devolvido para a unidade de origem'
              .$strComplementoUnidade
              .': é necessário que o Mapeamento de Envio Parcial esteja ativo, para a referida unidade, no seu órgão.'
          );
      }
    }
  }

  public function validarDestinoOrgaoRemetente(
      InfraException $objInfraException,
      $numIdRepositorioOrigem,
      $numIdEstruturaOrigem,
      $numIdRepositorioDestino,
      $numIdEstruturaDestino,
      $strAtributoValidacao = null
  )
    {
    if (!InfraString::isBolVazia($numIdRepositorioOrigem) &&
        !InfraString::isBolVazia($numIdEstruturaOrigem) &&
        !InfraString::isBolVazia($numIdRepositorioDestino) &&
        !InfraString::isBolVazia($numIdEstruturaDestino) &&
        $this->estruturasPertencemAoMesmoOrgao(
            $numIdRepositorioOrigem,
            $numIdEstruturaOrigem,
            $numIdRepositorioDestino,
            $numIdEstruturaDestino
        )) {
        $strMensagem = 'Não é possível realizar o envio externo para o próprio órgão remetente. '
            . 'Selecione o repositório de estruturas de outro órgão como destino.';

      if (InfraString::isBolVazia($strAtributoValidacao)) {
          $objInfraException->adicionarValidacao($strMensagem);
      } else {
          $objInfraException->adicionarValidacao($strMensagem, $strAtributoValidacao);
      }
    }
  }

  /**
   * Valida se o processo compartilhado com multiplos orgaos esta sendo expedido pela unidade que o enviou.
   *
   * O envio aberto e sincronizado fica restrito a duas unidades: a que enviou, na origem, e a que recebeu,
   * no destino. Na origem, portanto, as demais unidades em que o processo esteja aberto nao podem reenvia-lo,
   * ainda que exista mapeamento de envio parcial para o destino escolhido.
   *
   * @param  InfraException $objInfraException Acumulador das validacoes da expedicao
   * @param  int $dblIdProcedimento Processo a ser enviado
   * @param  string|null $strProtocoloFormatado Protocolo do processo, apresentado na mensagem
   * @param  string|null $strAtributoValidacao Atributo que agrupa a validacao na tela
   * @return void
   */
  public function validarUnidadeEnvioMultiplosOrgaos(
      InfraException $objInfraException,
      $dblIdProcedimento,
      $strProtocoloFormatado = null,
      $strAtributoValidacao = null
  )
    {
    if (InfraString::isBolVazia($dblIdProcedimento)) {
      return;
    }

      $objUnidadeEnvioDTO = $this->objProcessoEletronicoRN->obterUnidadeEnvioMultiplosOrgaos($dblIdProcedimento);

    if (is_null($objUnidadeEnvioDTO) ||
        $objUnidadeEnvioDTO->getNumIdUnidade() == SessaoSEI::getInstance()->getNumIdUnidadeAtual()) {
      return;
    }

      $strIdentificacaoProcesso = InfraString::isBolVazia($strProtocoloFormatado) ? $dblIdProcedimento : $strProtocoloFormatado;

      $strMensagem = 'O processo <b>'
          .$strIdentificacaoProcesso
          .'</b>, compartilhado com múltiplos órgãos, não pode ser enviado a partir desta unidade. '
          .'Para prosseguir com o envio é necessário acessar o processo por meio da unidade <b>'
          .$objUnidadeEnvioDTO->getStrSigla()
          .'</b>.';

    if (InfraString::isBolVazia($strAtributoValidacao)) {
        $objInfraException->adicionarValidacao($strMensagem);
    } else {
        $objInfraException->adicionarValidacao($strMensagem, $strAtributoValidacao);
    }
  }

    /**
     * Verifica se origem e destino são tramitados pelo mesmo SPE (mesmo certificado digital).
     *
     * A API do Tramita não informa o SPE de uma estrutura, então considera-se do mesmo SPE
     * a própria estrutura de origem e qualquer estrutura mapeada para unidade deste SEI, pois
     * todas as unidades mapeadas localmente são tramitadas com o certificado do remetente.
     * Estruturas da mesma hierarquia com SPE (certificado) distinto podem tramitar entre si.
     */
  public function estruturasPertencemAoMesmoOrgao(
      $numIdRepositorioOrigem,
      $numIdEstruturaOrigem,
      $numIdRepositorioDestino,
      $numIdEstruturaDestino
  )
    {
    if ((string) $numIdRepositorioOrigem !== (string) $numIdRepositorioDestino) {
        return false;
    }

    if ((string) $numIdEstruturaOrigem === (string) $numIdEstruturaDestino) {
        return true;
    }

      return $this->estruturaMapeadaParaUnidadeLocal($numIdEstruturaDestino);
  }

  protected function estruturaMapeadaParaUnidadeLocal($numIdEstrutura)
    {
      $strChaveCache = (string) $numIdEstrutura;
    if (!isset($this->arrCacheHierarquiaEstruturas[$strChaveCache])) {
        $objPenUnidadeDTO = new PenUnidadeDTO();
        $objPenUnidadeDTO->setNumIdUnidadeRH($numIdEstrutura);

        $objPenUnidadeRN = new PenUnidadeRN();
        $this->arrCacheHierarquiaEstruturas[$strChaveCache] = $objPenUnidadeRN->contar($objPenUnidadeDTO) > 0;
    }

      return $this->arrCacheHierarquiaEstruturas[$strChaveCache];
  }

  public function obterIdEstruturaUnidadeAtual()
    {
      $objUnidadeDTO = new PenUnidadeDTO();
      $objUnidadeDTO->retNumIdUnidadeRH();
      $objUnidadeDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());

      $objUnidadeDTO = $this->objUnidadeRN->consultarRN0125($objUnidadeDTO);
      return isset($objUnidadeDTO) ? $objUnidadeDTO->getNumIdUnidadeRH() : null;
  }

  private function validarDocumentacaoExistende(InfraException $objInfraException, ProcedimentoDTO $objProcedimentoDTO, $strAtributoValidacao, $sinProcessoEmBloco = false)
      {
    $arrObjDocumentoDTO = $objProcedimentoDTO->getArrObjDocumentoDTO();
    if(!isset($arrObjDocumentoDTO) || count($arrObjDocumentoDTO) == 0) {
      if ($sinProcessoEmBloco) {
        $strProtocoloFormatado = $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado();
        $mensagem = "Prezado(a) usuário(a), o processo $strProtocoloFormatado não possui documentos. "
          . "Dessa forma, não foi possível realizar sua inserção no bloco selecionado.";
        $objInfraException->adicionarValidacao($mensagem, $strAtributoValidacao);
      } else {
        $objInfraException->adicionarValidacao('Não é possível tramitar um processo sem documentos', $strAtributoValidacao);
      }
    }
  }

  private function validarDadosProcedimento(InfraException $objInfraException, ProcedimentoDTO $objProcedimentoDTO, $strAtributoValidacao)
    {
    if($objProcedimentoDTO->isSetStrDescricaoProtocolo() && InfraString::isBolVazia($objProcedimentoDTO->getStrDescricaoProtocolo())) {
        $objInfraException->adicionarValidacao("Descrição do processo {$objProcedimentoDTO->getStrProtocoloProcedimentoFormatado()} não informado.", $strAtributoValidacao);
    }

    if(!$objProcedimentoDTO->isSetArrObjParticipanteDTO() || count($objProcedimentoDTO->getArrObjParticipanteDTO()) == 0) {
        $objInfraException->adicionarValidacao("Interessados do processo {$objProcedimentoDTO->getStrProtocoloProcedimentoFormatado()} não informados.", $strAtributoValidacao);
    }
  }

  private function validarDadosDocumentos(InfraException $objInfraException, $arrDocumentoDTO, $strAtributoValidacao)
    {
    if(!empty($arrDocumentoDTO)) {
        $objDocMapDTO = new PenRelTipoDocMapEnviadoDTO();
        $objGenericoBD = new GenericoBD($this->inicializarObjInfraIBanco());
        $objPenRelHipoteseLegalEnvioRN = new PenRelHipoteseLegalEnvioRN();
        $strMapeamentoEnvioPadrao = $this->objPenParametroRN->getParametro("PEN_ESPECIE_DOCUMENTAL_PADRAO_ENVIO");

      foreach($arrDocumentoDTO as $objDocumentoDTO) {
        $objDocMapDTO->unSetTodos();
        $objDocMapDTO->setNumIdSerie($objDocumentoDTO->getNumIdSerie());

        if($objDocumentoDTO->getStrStaEstadoProtocolo() != ProtocoloRN::$TE_DOCUMENTO_CANCELADO) {
          if(empty($strMapeamentoEnvioPadrao) && $objGenericoBD->contar($objDocMapDTO) == 0) {
            $strDescricao = sprintf(
              'Não existe mapeamento de envio para %s no documento %s',
              $objDocumentoDTO->getStrNomeSerie(),
              $objDocumentoDTO->getStrProtocoloDocumentoFormatado()
            );

            $objInfraException->adicionarValidacao($strDescricao, $strAtributoValidacao);
          }

            $objHipoteseLegalDTO = new HipoteseLegalDTO();
            $objHipoteseLegalDTO->setNumIdHipoteseLegal($objDocumentoDTO->getNumIdHipoteseLegalProtocolo());
            $objHipoteseLegalDTO->setBolExclusaoLogica(false);
            $objHipoteseLegalDTO->retStrNome();
            $objHipoteseLegalDTO->retStrSinAtivo();
            $objHipoteseLegalRN = new HipoteseLegalRN();
            $dados = $objHipoteseLegalRN->consultar($objHipoteseLegalDTO);

          if ($objDocumentoDTO->getStrStaNivelAcessoLocalProtocolo()!=ProtocoloRN::$NA_PUBLICO) {
            if(!$dados) {
              return;
            }

            if (!empty($objDocumentoDTO->getNumIdHipoteseLegalProtocolo()) && empty($objPenRelHipoteseLegalEnvioRN->getIdHipoteseLegalPEN($objDocumentoDTO->getNumIdHipoteseLegalProtocolo()))) {
              $objInfraException->adicionarValidacao('Hipótese legal "'.$dados->getStrNome().'" do documento '.$objDocumentoDTO->getStrNomeSerie(). ' ' . $objDocumentoDTO->getStrProtocoloDocumentoFormatado() .' não mapeada', $strAtributoValidacao);
            }else{
              if($dados->getStrSinAtivo() == 'N') {
                  $objInfraException->adicionarValidacao('Hipótese legal "'.$dados->getStrNome().'" do documento '.$objDocumentoDTO->getStrNomeSerie(). ' ' . $objDocumentoDTO->getStrProtocoloDocumentoFormatado() .' está inativa', $strAtributoValidacao);
              }
            }
          }
        }
      }
    }
  }

  private function validarProcessoAbertoUnidade(InfraException $objInfraException, ProcedimentoDTO $objProcedimentoDTO, $strAtributoValidacao)
    {
      $objAtividadeDTO = new AtividadeDTO();
      $objAtividadeDTO->setDistinct(true);
      $objAtividadeDTO->retStrSiglaUnidade();
      $objAtividadeDTO->setOrdStrSiglaUnidade(InfraDTO::$TIPO_ORDENACAO_ASC);
      $objAtividadeDTO->setDblIdProtocolo($objProcedimentoDTO->getDblIdProcedimento());
      $objAtividadeDTO->setDthConclusao(null);

      $arrObjAtividadeDTO = $this->objAtividadeRN->listarRN0036($objAtividadeDTO);

    if(isset($arrObjAtividadeDTO) && count($arrObjAtividadeDTO) > 1) {
        $strSiglaUnidade = implode(', ', InfraArray::converterArrInfraDTO($arrObjAtividadeDTO, 'SiglaUnidade'));
        $objInfraException->adicionarValidacao("Não é possível tramitar um processo aberto em mais de uma unidade. ($strSiglaUnidade)", $strAtributoValidacao);
    }
  }

  public function validarProcessoIncluidoBlocoEmAndamento(InfraException $objInfraException, ProcedimentoDTO $objProcedimentoDTO, $strAtributoValidacao)
    {
      $concluido = [ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_CIENCIA_RECUSA, ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_CANCELADO, ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_CANCELADO_AUTOMATICAMENTE, ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_RECIBO_RECEBIDO_REMETENTE];

      $objPenBlocoProcessoDTO = new PenBlocoProcessoDTO();
      $objPenBlocoProcessoDTO->setDblIdProtocolo($objProcedimentoDTO->getDblIdProcedimento());
      $objPenBlocoProcessoDTO->retNumIdAndamento();
      $objPenBlocoProcessoDTO->retStrProtocoloFormatadoProtocolo();
      $objPenBlocoProcessoDTO->retNumIdBloco();

      $objPenBlocoProcessoRN = new PenBlocoProcessoRN();
      $arrPenBlocoProcessoDTO = $objPenBlocoProcessoRN->listar($objPenBlocoProcessoDTO);

    foreach ($arrPenBlocoProcessoDTO as $objPenBlocoProcessoDTO) {
      if (!in_array($objPenBlocoProcessoDTO->getNumIdAndamento(), $concluido)) {
        $objTramiteEmBlocoDTO = new TramiteEmBlocoDTO();
        $objTramiteEmBlocoDTO->setNumId($objPenBlocoProcessoDTO->getNumIdBloco());
        $objTramiteEmBlocoDTO->retNumOrdem();
        $objTramiteEmBlocoDTO->retStrSiglaUnidade();
        $objTramiteEmBlocoDTO->retStrDescricao();

        $objTramiteEmBlocoRN = new TramiteEmBlocoRN();
        $objTramiteEmBlocoDTO = $objTramiteEmBlocoRN->consultar($objTramiteEmBlocoDTO);

        $mensagem = "Prezado(a) usuário(a), o processo {$objPenBlocoProcessoDTO->getStrProtocoloFormatadoProtocolo()} encontra-se inserido no bloco {$objTramiteEmBlocoDTO->getNumOrdem()} - "
        . " {$objTramiteEmBlocoDTO->getStrDescricao()} da unidade {$objTramiteEmBlocoDTO->getStrSiglaUnidade()}."
        . " Para continuar com essa ação é necessário que o processo seja removido do bloco em questão.";
        $objInfraException->adicionarValidacao($mensagem, $strAtributoValidacao);
      }
    }
  }

  /**
   * Garante que o envio mantenha a natureza do processo (aberto/fechado) definida pelo primeiro tramite concluido.
   *
   * @param InfraException $objInfraException Instância da classe de exceção para registro dos erros
   * @param ProcedimentoDTO $objProcedimentoDTO Informações sobre o procedimento a ser enviado
   * @param bool $bolSinMultiplosOrgaos Indica se o envio é sem múltiplos órgãos
   * @param string|null $strAtributoValidacao Índice para o InfraException separar os processos
   *
   * @return void
   *
   * @throws InfraException Lança uma exceção caso a validação falhe.
   */
  public function validarNaturezaTramiteExpedicao(InfraException $objInfraException, ProcedimentoDTO $objProcedimentoDTO, $bolSinMultiplosOrgaos, $strAtributoValidacao = null)
  {
    $bolNaturezaAberta = $this->objProcessoEletronicoRN->obterNaturezaTramiteInicial($objProcedimentoDTO->getDblIdProcedimento());
    if ($bolNaturezaAberta === null || $bolNaturezaAberta === (bool) $bolSinMultiplosOrgaos) {
      return;
    }

    $strProtocolo = $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado();
    if ($bolNaturezaAberta) {
      $strMensagem = sprintf('O processo %s foi tramitado inicialmente como aberto (compartilhado com múltiplos órgãos) e não pode ser enviado como fechado.', $strProtocolo);
    } else {
      $strMensagem = sprintf('O processo %s foi tramitado inicialmente como fechado e não pode ser enviado como aberto (múltiplos órgãos).', $strProtocolo);
    }

    LogSEI::getInstance()->gravar($strMensagem, InfraLog::$ERRO);
    $objInfraException->adicionarValidacao($strMensagem, $strAtributoValidacao);
  }

  /**
   * Valida se o processo ainda possui trâmite/sincronização em andamento no Tramita GOV.BR
   *
   * Enquanto o trâmite anterior não é concluído, o Tramita GOV.BR rejeita o novo envio com mensagens
   * que não indicam a causa real do impedimento, como a inconsistência de hash de componentes digitais
   * (erro 0047). A validação antecipa o impedimento, orientando o usuário a aguardar a conclusão da
   * sincronização antes de realizar uma nova tentativa de envio.
   *
   * @param  InfraException $objInfraException Instância da classe de exceção para registro dos erros
   * @param  ProcedimentoDTO $objProcedimentoDTO Informações sobre o procedimento a ser enviado
   * @param  string $strAtributoValidacao Índice para o InfraException separar os processos
   * @param  int|null $numIdUnidadeDestino Unidade de destino do envio: so conta o tramite que envolve essa unidade
   * @param  int|null $numIdRepositorioDestino Repositorio de estruturas da unidade de destino
   * @param  bool|null $bolSinMultiplosOrgaos Envio de processo aberto/sincronizado (null quando ainda nao se sabe)
   * @return void
   */
  public function validarTramiteEmAndamento(InfraException $objInfraException, ProcedimentoDTO $objProcedimentoDTO, $strAtributoValidacao = null, $numIdUnidadeDestino = null, $numIdRepositorioDestino = null, $bolSinMultiplosOrgaos = null)
    {
      $strProtocoloFormatado = $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado();
      $arrNumeroRegistro = $this->objProcessoEletronicoRN->listarNumerosRegistroProcedimento($objProcedimentoDTO->getDblIdProcedimento());

      //NRE que o envio vai usar, tambem consultado no Tramita GOV.BR
    try {
        $arrNumeroRegistroEnvio = $this->listarNumerosRegistroEnvio($objProcedimentoDTO, $numIdUnidadeDestino, $bolSinMultiplosOrgaos);
    } catch (\Exception $e) {
        LogSEI::getInstance()->gravar('Falha ao identificar o NRE do envio do processo ' . $strProtocoloFormatado . '. Detalhes: ' . $e->getMessage(), InfraLog::$ERRO);
        $arrNumeroRegistroEnvio = [];
    }

      //Estruturas deste orgao: o tramite remetido por elas que aguarda apenas o processamento local do recibo (situacao 5)
      //nao impede o novo envio
    try {
        $objPenUnidadeDTO = new PenUnidadeDTO();
        $objPenUnidadeDTO->retNumIdUnidadeRH();
        $arrNumIdEstruturaLocal = InfraArray::converterArrInfraDTO((new GenericoBD($this->getObjInfraIBanco()))->listar($objPenUnidadeDTO), 'IdUnidadeRH');
        $numIdRepositorioLocal = $this->objPenParametroRN->getParametro('PEN_ID_REPOSITORIO_ORIGEM');
    } catch (\Exception $e) {
        LogSEI::getInstance()->gravar('Falha ao identificar as estruturas do orgao remetente do processo ' . $strProtocoloFormatado . '. Detalhes: ' . $e->getMessage(), InfraLog::$ERRO);
        $arrNumIdEstruturaLocal = [];
        $numIdRepositorioLocal = null;
    }

      $objTramiteEmAndamento = $this->objProcessoEletronicoRN->consultarTramiteEmAndamento(
          $strProtocoloFormatado,
          array_merge($arrNumeroRegistro, $arrNumeroRegistroEnvio),
          $numIdUnidadeDestino,
          $numIdRepositorioDestino,
          $arrNumIdEstruturaLocal,
          $numIdRepositorioLocal
      );

    if(!is_null($objTramiteEmAndamento)) {
        $strMensagem = sprintf(ProcessoEletronicoINT::TEE_EXPEDICAO_TRAMITE_EM_ANDAMENTO, $strProtocoloFormatado);
        LogSEI::getInstance()->gravar($strMensagem, InfraLog::$ERRO);
        $objInfraException->adicionarValidacao(
            $strMensagem,
            $strAtributoValidacao
        );
    }
  }

  private function validarNivelAcessoProcesso(InfraException $objInfraException, ProcedimentoDTO $objProcedimentoDTO, $strAtributoValidacao)
    {
    if ($objProcedimentoDTO->getStrStaNivelAcessoLocalProtocolo() == ProtocoloRN::$NA_SIGILOSO) {
        $objInfraException->adicionarValidacao('Não é possível tramitar um processo com informações sigilosas.', $strAtributoValidacao);
    }
  }

    /**
     * Valida existncia da Hiptese legal de Envio
     *
     * @param string $strAtributoValidacao
     */
  private function validarHipoteseLegalEnvio(InfraException $objInfraException, ProcedimentoDTO $objProcedimentoDTO, $strAtributoValidacao)
    {
    if ($objProcedimentoDTO->getStrStaNivelAcessoLocalProtocolo() == ProtocoloRN::$NA_RESTRITO) {
      if (empty($objProcedimentoDTO->getNumIdHipoteseLegalProtocolo())) {
        $objInfraException->adicionarValidacao('Não é possível tramitar um processo de nível restrito sem a hipótese legal mapeada.', $strAtributoValidacao);
      }

        $objHipoteseLegalDTO = new HipoteseLegalDTO();
        $objHipoteseLegalDTO->setNumIdHipoteseLegal($objProcedimentoDTO->getNumIdHipoteseLegalProtocolo());
        $objHipoteseLegalDTO->setBolExclusaoLogica(false);
        $objHipoteseLegalDTO->retStrNome();
        $objHipoteseLegalDTO->retStrSinAtivo();
        $objHipoteseLegalRN = new HipoteseLegalRN();
        $dados = $objHipoteseLegalRN->consultar($objHipoteseLegalDTO);

        $objPenRelHipoteseLegalEnvioRN = new PenRelHipoteseLegalEnvioRN();
      if(!empty($dados)) {
        if (!empty($objProcedimentoDTO->getNumIdHipoteseLegalProtocolo()) && empty($objPenRelHipoteseLegalEnvioRN->getIdHipoteseLegalPEN($objProcedimentoDTO->getNumIdHipoteseLegalProtocolo()))) {
          $objInfraException->adicionarValidacao('Hipótese legal "' . $dados->getStrNome() . '" do processo ' . $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado() . ' não mapeada', $strAtributoValidacao);
        }else{
          if($dados->getStrSinAtivo() == 'N') {
            $objInfraException->adicionarValidacao('Hipótese legal "' . $dados->getStrNome() . '" do processo ' . $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado() . ' está inativa', $strAtributoValidacao);
          }
        }
      }
    }
  }

  private function validarAssinaturas(InfraException $objInfraException, $objProcedimentoDTO, $strAtributoValidacao, $sinProcessoEmBloco = false) {

    $bolAssinaturaCorretas = true;

    $arrTiProcessoEletronico = [
      ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_ENVIO_MULTIPLOS_ORGAOS),
      ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_RECEBIMENTO_MULTIPLOS_ORGAOS),
    ];

    $objAtividadeDTO = new AtividadeDTO();
    $objAtividadeDTO->setDblIdProtocolo($objProcedimentoDTO->getDblIdProcedimento());
    $objAtividadeDTO->setNumIdTarefa($arrTiProcessoEletronico, InfraDTO::$OPER_IN);
    $objAtividadeDTO->setOrdDthAbertura(InfraDTO::$TIPO_ORDENACAO_ASC);
    $objAtividadeDTO->setNumMaxRegistrosRetorno(1);
    $objAtividadeDTO->retNumIdAtividade();
    $objAtividadeDTO->retNumIdTarefa();
    $objAtividadeDTO->retDblIdProcedimentoProtocolo();
  
    $objAtividadeRN = new AtividadeRN();
    $objAtividadeDTO = $objAtividadeRN->consultarRN0033($objAtividadeDTO);

    if (!empty($objAtividadeDTO) && $objAtividadeDTO->getNumIdTarefa() == ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_RECEBIMENTO_MULTIPLOS_ORGAOS)) {
        return;
    }

    $objDocumentoDTO = new DocumentoDTO();
    $objDocumentoDTO->setDblIdProcedimento($objProcedimentoDTO->getDblIdProcedimento());
    $objDocumentoDTO->retDblIdDocumento();
    $objDocumentoDTO->retStrStaDocumento();
    $objDocumentoDTO->retStrStaEstadoProtocolo();

    $objDocumentoRN = new DocumentoRN();
    $arrObjDocumentoDTO = (array)$objDocumentoRN->listarRN0008($objDocumentoDTO);

    if(!empty($arrObjDocumentoDTO)) {

        $objAssinaturaDTO = new AssinaturaDTO();
        $objAssinaturaDTO->setDistinct(true);
        $objAssinaturaDTO->retDblIdDocumento();

      foreach($arrObjDocumentoDTO as $objDocumentoDTO) {
        $objAssinaturaDTO->setDblIdDocumento($objDocumentoDTO->getDblIdDocumento());

        // Se o documento no tem assinatura e não foi cancelado então cai na regra de validao
        if($this->objAssinaturaRN->contarRN1324($objAssinaturaDTO) == 0 && $objDocumentoDTO->getStrStaEstadoProtocolo() != ProtocoloRN::$TE_DOCUMENTO_CANCELADO && ($objDocumentoDTO->getStrStaDocumento() == DocumentoRN::$TD_EDITOR_EDOC || $objDocumentoDTO->getStrStaDocumento() == DocumentoRN::$TD_EDITOR_INTERNO) ) {
            $bolAssinaturaCorretas = false;
        }
      }
    }

    if($bolAssinaturaCorretas !== true) {
      if ($sinProcessoEmBloco) {
        $strProtocoloFormatado = $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado();
        $mensagem = "Prezado(a) usuário(a), o processo $strProtocoloFormatado possui documentos gerados não assinados. "
              . "Dessa forma, não foi possível realizar sua inserção no bloco selecionado.";
        $objInfraException->adicionarValidacao($mensagem, $strAtributoValidacao);
      } else {
        $objInfraException->adicionarValidacao('Não é possível tramitar um processos com documentos gerados e não assinados', $strAtributoValidacao);
      }
    }
  }

  private function validarProcedimentoCompartilhadoSeiFederacao(InfraException $objInfraException, $objProcedimentoDTO, $strAtributoValidacao)
    {
      $bolProcedimentoCompartilhado = false;
      $objProtocoloFederacaoDTO = new ProtocoloFederacaoDTO();
      $objProtocoloFederacaoDTO->setStrProtocoloFormatadoPesquisa($objProcedimentoDTO->getStrProtocoloProcedimentoFormatadoPesquisa());
      $objProtocoloFederacaoDTO->retStrProtocoloFormatado();

      $objProtocoloFederacaoRN = new ProtocoloFederacaoRN();
      $arrObjProtocoloFederacaoDTO = (array) $objProtocoloFederacaoRN->listar($objProtocoloFederacaoDTO);

    if(!empty($arrObjProtocoloFederacaoDTO)) {

      if (count($arrObjProtocoloFederacaoDTO) > 0) {
        $bolProcedimentoCompartilhado = true;
      }
    }

    if($bolProcedimentoCompartilhado) {
        $objInfraException->adicionarValidacao('Não é possível tramitar o processo pois ele foi compartilhado através do SEI Federação.', $strAtributoValidacao);
    }
  }

    /**
     * Valida se o processo pode ser bloqueado pelo sistema antes do seu envio
     *
     * Regra necessária para evitar que regras internas do SEI ou módulos possam impedir o bloqueio do processo após o seu envio externo,
     * exceção esta que pode deixar o processo aberto tanto no remetente como no destinatário.
     */
  protected function validarPossibilidadeBloqueioControlado($objProcedimentoDTO)
    {
      // Bloqueia temporariamente o processo para garantir que não exista restrições sobre ele
      $objProcedimentoRN = new ProcedimentoRN();
      $objProcedimentoRN->bloquear([$objProcedimentoDTO]);

      // Desfaz a operação anterior para voltar ao estado original do processo
      $objProtocoloDTOBanco = new ProcedimentoDTO();
      $objProtocoloDTOBanco->setDblIdProcedimento($objProcedimentoDTO->getDblIdProcedimento());
      $objProtocoloDTOBanco->retStrStaEstadoProtocolo();
      $objProcedimentoRN->consultarRN0201($objProtocoloDTOBanco);
      $objProcedimentoRN->desbloquear([$objProcedimentoDTO]);
  }

    /**
    * Validação das pré-condições necessárias para que um processo e seus documentos possam ser expedidos para outra entidade
    * @param  InfraException  $objInfraException  Instncia da classe de exceo para registro dos erros
    * @param  ProcedimentoDTO $objProcedimentoDTO Informações sobre o procedimento a ser expedido
    * @param string $strAtributoValidacao índice para o InfraException separar os processos
    */
  public function validarPreCondicoesExpedirProcedimento(
      InfraException $objInfraException,
      ProcedimentoDTO $objProcedimentoDTO,
      $strAtributoValidacao = null,
      $bolSinProcessamentoEmBloco = false,
      $sinProcessoEmBloco = false
    ) {
    $this->validarDadosProcedimento($objInfraException, $objProcedimentoDTO, $strAtributoValidacao);
    $this->validarDadosDocumentos($objInfraException, $objProcedimentoDTO->getArrObjDocumentoDTO(), $strAtributoValidacao);
    $this->validarDocumentacaoExistende($objInfraException, $objProcedimentoDTO, $strAtributoValidacao, $sinProcessoEmBloco);
    $this->validarProcessoAbertoUnidade($objInfraException, $objProcedimentoDTO, $strAtributoValidacao);
    $this->validarNivelAcessoProcesso($objInfraException, $objProcedimentoDTO, $strAtributoValidacao);
    $this->validarHipoteseLegalEnvio($objInfraException, $objProcedimentoDTO, $strAtributoValidacao);
    $this->validarAssinaturas($objInfraException, $objProcedimentoDTO, $strAtributoValidacao, $sinProcessoEmBloco);

    try{
      if(!$bolSinProcessamentoEmBloco) {
        $this->validarPossibilidadeBloqueio($objProcedimentoDTO);
      }
    }catch(Exception $e){
        $objInfraException->adicionarValidacao($e, $strAtributoValidacao);
    }

    if (InfraUtil::compararVersoes(SEI_VERSAO, ">=", "4.0.0")) {
        $this->validarProcedimentoCompartilhadoSeiFederacao($objInfraException, $objProcedimentoDTO, $strAtributoValidacao);
    }
  }

  /**
   * Validação das pré-condições necessárias para que um processo e seus documentos possam ser sincronizados para outra entidade
   *
   * @param InfraException $objInfraException Instância da classe de exceção para registro dos erros
   * @param ProcedimentoDTO $objProcedimentoDTO Informações sobre o procedimento a ser sincronizado
   * @param string $strAtributoValidacao Índice para o InfraException separar os processos
   * @param bool $sinProcessoEmBloco Indica se o processo está sendo processado em bloco, para adequação das mensagens de validação
   * @return void
   * @throws InfraException Exceção lançada caso alguma pré-condição não seja atendida
   */
  public function validarPreCondicoesSincronizarProcedimento(
      InfraException $objInfraException,
      ProcedimentoDTO $objProcedimentoDTO,
      $strAtributoValidacao = null,
      $sinProcessoEmBloco = false
  ) {
    $this->validarDadosProcedimento($objInfraException, $objProcedimentoDTO, $strAtributoValidacao);
    $this->validarDadosDocumentos($objInfraException, $objProcedimentoDTO->getArrObjDocumentoDTO(), $strAtributoValidacao);
    $this->validarDocumentacaoExistende($objInfraException, $objProcedimentoDTO, $strAtributoValidacao, $sinProcessoEmBloco);
    $this->validarNivelAcessoProcesso($objInfraException, $objProcedimentoDTO, $strAtributoValidacao);
    $this->validarHipoteseLegalEnvio($objInfraException, $objProcedimentoDTO, $strAtributoValidacao);
    $this->validarAssinaturas($objInfraException, $objProcedimentoDTO, $strAtributoValidacao, $sinProcessoEmBloco);
  }

  public function verificarProcessosAbertoNaUnidade(InfraException $objInfraException, array $arrProtocolosOrigem)
    {
      $naoAbertoUnidadeAtual = false;
    foreach ($arrProtocolosOrigem as $dblIdProcedimento) {
        $objExpedirProcedimentosRN = new ExpedirProcedimentoRN();
        $objProcedimentoDTO = $objExpedirProcedimentosRN->consultarProcedimento($dblIdProcedimento);

        $strProtocoloFormatado = $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado();

        $objAtividadeDTO = new AtividadeDTO();
        $objAtividadeDTO->setDistinct(true);
        $objAtividadeDTO->retStrSiglaUnidade();
        $objAtividadeDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
        $objAtividadeDTO->setOrdStrSiglaUnidade(InfraDTO::$TIPO_ORDENACAO_ASC);
        $objAtividadeDTO->setDblIdProtocolo($objProcedimentoDTO->getDblIdProcedimento());
        $objAtividadeDTO->setDthConclusao(null);

        $arrObjAtividadeDTO = $this->objAtividadeRN->listarRN0036($objAtividadeDTO);
      if(count($arrObjAtividadeDTO) == 0) {
        if ($naoAbertoUnidadeAtual == false) {
            $naoAbertoUnidadeAtual = true;
            $objInfraException->adicionarValidacao("Verifique o(s) seguinte(s) impedimento(s) para a realização do trâmite:");
        }
        $objInfraException->adicionarValidacao("O processo {$strProtocoloFormatado} não possui andamento aberto nesta unidade;");
      }
    }

    if ($naoAbertoUnidadeAtual == true) {
        $objInfraException->adicionarValidacao("É necessário excluir o(s) processo(s) citado(s) do bloco.");
    }
  }

  public function validarProcessoAbertoEmOutraUnidade($objInfraException, $arrProtocolosOrigem, $sinProcessoEmBloco = false)
    {
    foreach ($arrProtocolosOrigem as $dblIdProcedimento) {

        $objExpedirProcedimentosRN = new ExpedirProcedimentoRN();
        $objProcedimentoDTO = $objExpedirProcedimentosRN->consultarProcedimento($dblIdProcedimento);

        $strProtocoloFormatado = $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado();

      if (empty($objProcedimentoDTO)) {
        throw new InfraException('Módulo do Tramita: Procedimento ' . $strProtocoloFormatado . ' não foi localizado', 'Desconhecido');
      }

        $objProcedimentoDTO->setArrObjDocumentoDTO($objExpedirProcedimentosRN->listarDocumentos($dblIdProcedimento));
        $objProcedimentoDTO->setArrObjParticipanteDTO($objExpedirProcedimentosRN->listarInteressados($dblIdProcedimento));
        $objExpedirProcedimentosRN->validarPreCondicoesExpedirProcedimento($objInfraException, $objProcedimentoDTO, null, false, $sinProcessoEmBloco);
    }
  }

  public function trazerTextoSeContemValidacoes($objInfraException)
    {
    if ($objInfraException->contemValidacoes()) {
        $arrErros = [];
        $mensagem = "";
        $listaValidacoes = $objInfraException->getArrObjInfraValidacao();
      foreach ($listaValidacoes as $index => $objInfraValidacao) {
        $strAtributo = $objInfraValidacao->getStrAtributo();
        if (!array_key_exists($strAtributo, $arrErros)) {
            $arrErros[$strAtributo] = [];
        }
        $textoMensagem = mb_check_encoding($objInfraValidacao->getStrDescricao(), 'UTF-8')
            ? mb_convert_encoding($objInfraValidacao->getStrDescricao(), 'UTF-8', 'ISO-8859-1')
            : $objInfraValidacao->getStrDescricao();
        $arrErros[$strAtributo][] = $textoMensagem;
        $mensagem .= ($index + 1) . ". " . $textoMensagem . "; ";
      }

        return $mensagem;
    }

      return null;
  }

  private function obterNivelSigiloPEN($strNivelSigilo)
    {
    switch ($strNivelSigilo) {
      case ProtocoloRN::$NA_PUBLICO:
          return self::STA_SIGILO_PUBLICO;
      case ProtocoloRN::$NA_RESTRITO:
          return self::STA_SIGILO_RESTRITO;
      case ProtocoloRN::$NA_SIGILOSO:
          return self::STA_SIGILO_SIGILOSO;
    }
  }


  public function listarProcessosApensados($dblIdProcedimentoAtual, $idUnidadeAtual, $strPalavrasPesquisa = '', $numRegistros = 15)
    {

      $arrObjProcessosApensados = [];

    try{
        $objInfraException = new InfraException();
        $idUnidadeAtual = filter_var($idUnidadeAtual, FILTER_SANITIZE_NUMBER_INT);

      if(!$idUnidadeAtual) {
        $objInfraException->adicionarValidacao('Processo inválido.');
      }

        $objInfraException->lancarValidacoes();
        //Pesquisar procedimentos que esto abertos na unidade atual
        $objAtividadeDTO = new AtividadeDTO();
        $objAtividadeDTO->setDistinct(true);
        $objAtividadeDTO->retDblIdProtocolo();
        $objAtividadeDTO->retStrProtocoloFormatadoProtocolo();
        $objAtividadeDTO->retNumIdUnidade();
        $objAtividadeDTO->retStrDescricaoUnidadeOrigem();
        $objAtividadeDTO->setNumIdUnidade($idUnidadeAtual);
        $objAtividadeDTO->setDblIdProtocolo($dblIdProcedimentoAtual, InfraDTO::$OPER_DIFERENTE);
        $objAtividadeDTO->setDthConclusao(null);
        $objAtividadeDTO->setStrStaEstadoProtocolo(ProtocoloRN::$TE_NORMAL);

        $arrPalavrasPesquisa = explode(' ', (string) $strPalavrasPesquisa);
      for($i=0; $i<count($arrPalavrasPesquisa); $i++) {
          $arrPalavrasPesquisa[$i] = '%'.$arrPalavrasPesquisa[$i].'%';
      }

      if (count($arrPalavrasPesquisa)==1) {
          $objAtividadeDTO->setStrProtocoloFormatadoProtocolo($arrPalavrasPesquisa[0], InfraDTO::$OPER_LIKE);
      }else{
          $objAtividadeDTO->unSetStrProtocoloFormatadoProtocolo();
          $a = array_fill(0, count($arrPalavrasPesquisa), 'ProtocoloFormatadoProtocolo');
          $b = array_fill(0, count($arrPalavrasPesquisa), InfraDTO::$OPER_LIKE);
          $d = array_fill(0, count($arrPalavrasPesquisa)-1, InfraDTO::$OPER_LOGICO_AND);
          $objAtividadeDTO->adicionarCriterio($a, $b, $arrPalavrasPesquisa, $d);
      }

        $arrResultado = [];
        $arrObjAtividadeDTO = $this->objAtividadeRN->listarRN0036($objAtividadeDTO);
        $arrObjAtividadeDTOIndexado = InfraArray::indexarArrInfraDTO($arrObjAtividadeDTO, 'ProtocoloFormatadoProtocolo', true);

      foreach ($arrObjAtividadeDTOIndexado as $value) {

        if(is_array($value) && count($value) == 1) {
            $arrResultado[] = $value[0];
        }
      }

        $arrObjProcessosApensados = array_slice($arrResultado, 0, $numRegistros);

    } catch(Exception $e) {
        throw new InfraException("Módulo do Tramita: Error Processing Request", $e);
    }

      return $arrObjProcessosApensados;
  }


  public function listarProcessosAbertos($dblIdProcedimentoAtual, $idUnidadeAtual)
    {
      $objAtividadeDTO = new AtividadeDTO();
      $objAtividadeDTO->setDistinct(true);
      $objAtividadeDTO->retDblIdProtocolo();
      $objAtividadeDTO->retNumIdUnidade();
      $objAtividadeDTO->setDblIdProtocolo($dblIdProcedimentoAtual, InfraDTO::$OPER_DIFERENTE);
      $objAtividadeDTO->setDthConclusao(null);
      $objAtividadeDTO->setStrStaEstadoProtocolo(ProtocoloRN::$TE_NORMAL);

      $arrObjAtividadeDTO = $this->objAtividadeRN->listarRN0036($objAtividadeDTO);

      $arrayProcedimentos = [];

    foreach($arrObjAtividadeDTO as $atividade){
        $arrayProcedimentos[$atividade->getDblIdProtocolo()][$atividade->getNumIdUnidade()] = 1;
    }

      return $arrayProcedimentos;
  }

  public function listarProcessosApensadosAvancado(AtividadeDTO $objAtividadeDTO, $dblIdProcedimentoAtual, $idUnidadeAtual, $strPalavrasPesquisa = '', $strDescricaoPesquisa = '', $numRegistros = 15)
    {

      $arrObjProcessosApensados = [];

    try {
        $objInfraException = new InfraException();
        $idUnidadeAtual = filter_var($idUnidadeAtual, FILTER_SANITIZE_NUMBER_INT);

      if(!$idUnidadeAtual) {
        $objInfraException->adicionarValidacao('Processo inválido.');
      }

        $objInfraException->lancarValidacoes();
        //Pesquisar procedimentos que esto abertos na unidade atual

        $objAtividadeDTO->setDistinct(true);
        $objAtividadeDTO->retDblIdProtocolo();
        $objAtividadeDTO->retStrProtocoloFormatadoProtocolo();
        $objAtividadeDTO->retNumIdUnidade();
        $objAtividadeDTO->retStrDescricaoUnidadeOrigem();
        $objAtividadeDTO->setNumIdUnidade($idUnidadeAtual);
        $objAtividadeDTO->setDblIdProtocolo($dblIdProcedimentoAtual, InfraDTO::$OPER_DIFERENTE);
        $objAtividadeDTO->setDthConclusao(null);
        $objAtividadeDTO->setStrStaEstadoProtocolo(ProtocoloRN::$TE_NORMAL);

        $arrPalavrasPesquisa = explode(' ', (string) $strPalavrasPesquisa);
      for($i=0; $i<count($arrPalavrasPesquisa); $i++) {
          $arrPalavrasPesquisa[$i] = '%'.$arrPalavrasPesquisa[$i].'%';
      }

      if (count($arrPalavrasPesquisa)==1) {
          $objAtividadeDTO->setStrProtocoloFormatadoProtocolo($arrPalavrasPesquisa[0], InfraDTO::$OPER_LIKE);
      }else{
          $objAtividadeDTO->unSetStrProtocoloFormatadoProtocolo();
          $a = array_fill(0, count($arrPalavrasPesquisa), 'ProtocoloFormatadoProtocolo');
          $b = array_fill(0, count($arrPalavrasPesquisa), InfraDTO::$OPER_LIKE);
          $d = array_fill(0, count($arrPalavrasPesquisa)-1, InfraDTO::$OPER_LOGICO_AND);
          $objAtividadeDTO->adicionarCriterio($a, $b, $arrPalavrasPesquisa, $d);
      }

        $arrResultado = [];
        $arrObjAtividadeDTO = $this->objAtividadeRN->listarRN0036($objAtividadeDTO);
        $arrObjAtividadeDTOIndexado = InfraArray::indexarArrInfraDTO($arrObjAtividadeDTO, 'ProtocoloFormatadoProtocolo', true);

      foreach ($arrObjAtividadeDTOIndexado as $value) {

        if(is_array($value) && count($value) == 1) {
            $arrResultado[] = $value[0];
        }
      }

        $arrObjProcessosApensados = array_slice($arrResultado, 0, $numRegistros);

    } catch(Exception $e) {
        throw new InfraException("Módulo do Tramita: Error Processing Request", $e);
    }

      return $arrObjProcessosApensados;
  }

    /**
     * Método responsável por realizar o particionamento do componente digital a ser enviado, de acordo com o parametro (TamanhoBlocoArquivoTransferencia)
     *
     * @author Josinaldo Júnior <josinaldo.junior@basis.com.br>
     * @param  $strCaminhoAnexo
     * @param  $dadosDoComponenteDigital
     * @param  $nrTamanhoArquivoMb
     * @param  $nrTamanhoMegasMaximo
     * @param  $nrTamanhoBytesMaximo
     * @param  $objComponenteDigitalDTO
     * @throws InfraException
     */
  private function particionarComponenteDigitalParaEnvio($strCaminhoAnexo, $dadosDoComponenteDigital, $nrTamanhoArquivoMb, $nrTamanhoMegasMaximo,
        $nrTamanhoBytesMaximo, $bolSinProcessamentoEmBloco = false, $bolReproducaoUltimoTramite = false
    ) {
      //Faz o cálculo para obter a quantidade de partes que o arquivo será particionado, sempre arrendondando para cima
      $qtdPartes = ceil($nrTamanhoArquivoMb / $nrTamanhoMegasMaximo);
      //Abre o arquivo para leitura
      $fp = fopen($strCaminhoAnexo, "rb");

    try {
        $inicio = 0;
        //Lê o arquivo em partes para realizar o envio
      for ($i = 1; $i <= $qtdPartes; $i++)
        {
        $parteDoArquivo      = stream_get_contents($fp, $nrTamanhoBytesMaximo, $inicio);
        $tamanhoParteArquivo = strlen($parteDoArquivo);
        $fim = $inicio + $tamanhoParteArquivo;
        try{
            $this->enviarParteDoComponenteDigital($inicio, $fim, $parteDoArquivo, $dadosDoComponenteDigital);
          if(!$bolSinProcessamentoEmBloco && !$bolReproducaoUltimoTramite) {
            $this->barraProgresso->mover($this->contadorDaBarraDeProgresso);
          }
            $this->contadorDaBarraDeProgresso++;
        }catch (Exception){
            //Armazena as partes que não foram enviadas para tentativa de reenvio posteriormente
            $arrPartesComponentesDigitaisNaoEnviadas[] = $inicio;
        }
        $inicio = ($nrTamanhoBytesMaximo * $i);
      }

        //Verifica se existem partes do componente digital que não foram enviadas para tentar realizar o envio novamente
      if(isset($arrPartesComponentesDigitaisNaoEnviadas)) {
          $nrTotalPartesNaoEnviadas = count($arrPartesComponentesDigitaisNaoEnviadas);
          $i = 1;
          //Percorre as partes que n<E3>o foram enviadas para reenvia-las
        foreach ($arrPartesComponentesDigitaisNaoEnviadas as $parteComponenteNaoEnviada)
          {
          $conteudoDaParteNaoEnviadaDoArquivo = stream_get_contents($fp, $nrTamanhoBytesMaximo, $parteComponenteNaoEnviada);
          $fim = ($parteComponenteNaoEnviada + strlen($conteudoDaParteNaoEnviadaDoArquivo));
          $this->enviarParteDoComponenteDigital($parteComponenteNaoEnviada, $fim, $conteudoDaParteNaoEnviadaDoArquivo, $dadosDoComponenteDigital);
          $i++;
        }
      }
    } finally {
        fclose($fp);
    }
  }


    /**
     * Método responsavel por realizar o envio de uma parte especifica de um componente digital
     *
     * @author Josinaldo Júnior <josinaldo.junior@basis.com.br>
     * @param  $parInicio
     * @param  $parFim
     * @param  $parParteDoArquivo
     * @param  $parDadosDoComponenteDigital
     */
  private function enviarParteDoComponenteDigital($parInicio, $parFim, $parParteDoArquivo, $parDadosDoComponenteDigital)
    {
      //Cria um objeto com as informa<E7><F5>es da parte do componente digital
      $identificacaoDaParte = new stdClass();
      $identificacaoDaParte->inicio = $parInicio;
      $identificacaoDaParte->fim = $parFim;
      $parDadosDoComponenteDigital->identificacaoDaParte = $identificacaoDaParte;
      $parDadosDoComponenteDigital->conteudoDaParteDeComponenteDigital = $parParteDoArquivo;

      $parametros = new stdClass();
      $parametros->dadosDaParteDeComponenteDigital = $parDadosDoComponenteDigital;

      //Envia uma parte de um componente digital para o barramento
      $this->objProcessoEletronicoRN->enviarParteDeComponenteDigital($parametros);
  }


    /**
     * Método responsável por realizar o envio da parte de um componente digital
     *
     * @author Josinaldo Júnior <josinaldo.junior@basis.com.br>
     * @param  $parametros
     * @return mixed
     * @throws InfraException
     */
  public function enviarParteDeComponenteDigital($parametros)
    {
    try {
        return $this->getObjPenWs()->enviarParteDeComponenteDigital($parametros);
    } catch (\Exception $e) {
        $mensagem = "Falha no envio de parte componente digital";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }


    /**
     * Método responsável por sinalizar o término do envio das partes de um componente digital
     *
     * @author Josinaldo Júnior <josinaldo.junior@basis.com.br>
     * @param  $parametros
     * @return mixed
     * @throws InfraException
     */
  public function sinalizarTerminoDeEnvioDasPartesDoComponente($parametros)
    {
    try {
        return $this->getObjPenWs()->sinalizarTerminoDeEnvioDasPartesDoComponente($parametros);
    } catch (\Exception $e) {
        $mensagem = "Falha em sinalizar o término de envio das partes do componente digital";
        $detalhes = InfraString::formatarJavaScript($this->tratarFalhaWebService($e));
        throw new InfraException($mensagem, $e, $detalhes);
    }
  }


    /**
     * Recebe o recibo de tramite do procedimento do barramento
     *
     * @param  int $parNumIdTramite
     * @return bool
     */
  protected function receberReciboDeEnvioControlado($parNumIdTramite)
    {
    if (empty($parNumIdTramite)) {
        return false;
    }

    try {
        $objReciboTramiteEnviadoDTO = new ReciboTramiteEnviadoDTO();
        $objReciboTramiteEnviadoDTO->setNumIdTramite($parNumIdTramite);
        $objGenericoBD = new GenericoBD($this->inicializarObjInfraIBanco());

      if ($objGenericoBD->contar($objReciboTramiteEnviadoDTO) > 0) {
          return false;
      }

        $objReciboEnvio = $this->objProcessoEletronicoRN->receberReciboDeEnvio($parNumIdTramite);
        $objDateTime = new DateTime($objReciboEnvio->reciboDeEnvio->dataDeRecebimentoDoUltimoComponenteDigital);

        $objReciboTramiteDTO = new ReciboTramiteEnviadoDTO();
        $objReciboTramiteDTO->setStrNumeroRegistro($objReciboEnvio->reciboDeEnvio->NRE);
        $objReciboTramiteDTO->setNumIdTramite($objReciboEnvio->reciboDeEnvio->IDT);
        $objReciboTramiteDTO->setDthRecebimento($objDateTime->format('d/m/Y H:i:s'));
        $objReciboTramiteDTO->setStrCadeiaCertificado($objReciboEnvio->cadeiaDoCertificado);
        $objReciboTramiteDTO->setStrHashAssinatura($objReciboEnvio->hashDaAssinatura);
        $objGenericoBD->cadastrar($objReciboTramiteDTO);

      if(isset($objReciboEnvio->reciboDeEnvio->hashDoComponenteDigital)) {
          $objReciboEnvio->reciboDeEnvio->hashDoComponenteDigital = !is_array($objReciboEnvio->reciboDeEnvio->hashDoComponenteDigital) ? [$objReciboEnvio->reciboDeEnvio->hashDoComponenteDigital] : $objReciboEnvio->reciboDeEnvio->hashDoComponenteDigital;
        if($objReciboEnvio->reciboDeEnvio->hashDoComponenteDigital && is_array($objReciboEnvio->reciboDeEnvio->hashDoComponenteDigital)) {
          foreach($objReciboEnvio->reciboDeEnvio->hashDoComponenteDigital as $strHashComponenteDigital){
            $objReciboTramiteHashDTO = new ReciboTramiteHashDTO();
            $objReciboTramiteHashDTO->setStrNumeroRegistro($objReciboEnvio->reciboDeEnvio->NRE);
            $objReciboTramiteHashDTO->setNumIdTramite($objReciboEnvio->reciboDeEnvio->IDT);
            $objReciboTramiteHashDTO->setStrHashComponenteDigital($strHashComponenteDigital);
            $objReciboTramiteHashDTO->setStrTipoRecibo(ProcessoEletronicoRN::$STA_TIPO_RECIBO_ENVIO);

            $objGenericoBD->cadastrar($objReciboTramiteHashDTO);
          }
        }
      }

        return true;

    } catch (\Exception $e) {
        $strMensagem = "Falha na obtenção do recibo de envio de protocolo do trâmite $parNumIdTramite. $e";
        LogSEI::getInstance()->gravar($strMensagem, InfraLog::$ERRO);
    }
  }

    /**
     * Atualiza os dados do protocolo somente para o modulo PEN
     *
     * @param int $dblIdProtocolo
     */
  protected function atualizarPenProtocolo($dblIdProtocolo = 0)
    {

      $objProtocoloDTO = new PenProtocoloDTO();
      $objProtocoloDTO->setDblIdProtocolo($dblIdProtocolo);
      $objProtocoloDTO->retTodos();
      $objProtocoloDTO->getNumMaxRegistrosRetorno(1);

      $objProtocoloBD = new ProtocoloBD($this->getObjInfraIBanco());
      $objProtocoloDTO = $objProtocoloBD->consultar($objProtocoloDTO);

    if(empty($objProtocoloDTO)) {

        $objProtocoloDTO = new PenProtocoloDTO();
        $objProtocoloDTO->setDblIdProtocolo($dblIdProtocolo);
        $objProtocoloDTO->setStrSinObteveRecusa('N');

        $objProtocoloBD->cadastrar($objProtocoloDTO);
    }
    else {

        $objProtocoloDTO->setStrSinObteveRecusa('N');
        $objProtocoloBD->alterar($objProtocoloDTO);
    }
  }

    /**
     * Cancela uma expedio de um Procedimento para outra unidade
     *
     * @param  int $dblIdProcedimento
     * @throws InfraException
     */
  protected function cancelarTramiteControlado($dblIdProcedimento)
    {
      //Busca os dados do protocolo
      $objProtocoloDTO = new ProtocoloDTO();
      $objProtocoloDTO->retStrProtocoloFormatado();
      $objProtocoloDTO->retDblIdProtocolo();
      $objProtocoloDTO->setDblIdProtocolo($dblIdProcedimento);

      $objProtocoloBD = new ProtocoloBD($this->getObjInfraIBanco());
      $objProtocoloDTO = $objProtocoloBD->consultar($objProtocoloDTO);

      $this->cancelarTramiteInterno($objProtocoloDTO);

  }

  protected function cancelarTramiteInternoControlado(ProtocoloDTO $objDtoProtocolo)
    {
      //Obtem o id_rh que representa a unidade no barramento
      $numIdRespositorio = $this->objPenParametroRN->getParametro('PEN_ID_REPOSITORIO_ORIGEM');

      //Obtem os dados da unidade
      $objPenUnidadeDTO = new PenUnidadeDTO();
      $objPenUnidadeDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
      $objPenUnidadeDTO->retNumIdUnidadeRH();

      $objGenericoBD = new GenericoBD($this->inicializarObjInfraIBanco());
      $objPenUnidadeDTO = $objGenericoBD->consultar($objPenUnidadeDTO);

      $dblIdProcedimento = $objDtoProtocolo->getDblIdProtocolo();

      // Atualizar aqui PenBlocoProcessoDTO PenBlocoProcessoRN
      $objPenBlocoProcessoDTO = new PenBlocoProcessoDTO();
      $objPenBlocoProcessoDTO->retTodos();
      $objPenBlocoProcessoDTO->setDblIdProtocolo($dblIdProcedimento);
      $objPenBlocoProcessoDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
      $objPenBlocoProcessoDTO->setNumIdAndamento([ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_NAO_INICIADO, ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_INICIADO, ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_COMPONENTES_ENVIADOS_REMETENTE], InfraDTO::$OPER_IN);
      $objPenBlocoProcessoDTO->setNumMaxRegistrosRetorno(1);

      $objPenBlocoProcessoRN = new PenBlocoProcessoRN();
      $objPenBlocoProcessoDTO = $objPenBlocoProcessoRN->consultar($objPenBlocoProcessoDTO);
      $cancelarLote=false;

    if(!is_null($objPenBlocoProcessoDTO)) {
        $cancelarLote=true;
    }

    if(!$cancelarLote) {

        $objTramiteDTO = new TramiteDTO();
        $objTramiteDTO->setNumIdProcedimento($objDtoProtocolo->getDblIdProtocolo());
        $objTramiteDTO->setStrStaTipoTramite(ProcessoEletronicoRN::$STA_TIPO_TRAMITE_ENVIO);
        $objTramiteDTO->setOrd('Registro', InfraDTO::$TIPO_ORDENACAO_DESC);
        $objTramiteDTO->setNumMaxRegistrosRetorno(1);
        $objTramiteDTO->retNumIdTramite();

        $objTramiteBD = new TramiteBD($this->getObjInfraIBanco());
        $objTramiteDTO = $objTramiteBD->consultar($objTramiteDTO);

      if(!isset($objTramiteDTO)) {
          throw new InfraException("Trâmite não encontrado para o processo {$objDtoProtocolo->getDblIdProtocolo()}.");
      }

        $tramites = $this->objProcessoEletronicoRN->consultarTramites($objTramiteDTO->getNumIdTramite(), null, $objPenUnidadeDTO->getNumIdUnidadeRH(), null, null, $numIdRespositorio);
        $tramite = $tramites ? $tramites[0] : null;

      if (!$tramite) {
          $numIdTramite = $objTramiteDTO->getNumIdTramite();
          $numIdProtoloco = $objDtoProtocolo->getDblIdProtocolo();
          throw new InfraException("Módulo do Tramita: Trâmite $numIdTramite não encontrado para o processo $numIdProtoloco.");
      }

        //Verifica se o trâmite est com o status de iniciado
      if ($tramite->situacaoAtual == ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_INICIADO) {
          $this->objProcessoEletronicoRN->cancelarTramite($tramite->IDT);
          return true;
      }

        //Busca o processo eletrônico
        $objDTOFiltro = new ProcessoEletronicoDTO();
        $objDTOFiltro->setDblIdProcedimento($dblIdProcedimento);
        $objDTOFiltro->retStrNumeroRegistro();
        $objDTOFiltro->setNumMaxRegistrosRetorno(1);

        $objBD = new ProcessoEletronicoBD($this->getObjInfraIBanco());
        $objProcessoEletronicoDTO = $objBD->consultar($objDTOFiltro);

      if (empty($objProcessoEletronicoDTO)) {
          throw new InfraException('Módulo do Tramita: Não foi encontrado o processo pelo ID ' . $dblIdProcedimento);
      }

        //Armazena a situao atual
        $numSituacaoAtual = $tramite->situacaoAtual;

        //Valida os status
      switch ($numSituacaoAtual) {
        case ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_RECIBO_ENVIADO_DESTINATARIO:
            throw new InfraException("Módulo do Tramita: O sistema destinatário já iniciou o recebimento desse processo, portanto não é possível realizar o cancelamento");
        case ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_RECIBO_RECEBIDO_REMETENTE:
            throw new InfraException("Módulo do Tramita: O sistema destinatário já recebeu esse processo, portanto não é possivel realizar o cancelamento");
        case ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_RECUSADO:
            throw new InfraException("Módulo do Tramita: O trâmite externo para esse processo encontra-se recusado.");
      }

        // Solicitação de cancelamento de tramite de processo ao TramitaGOV.br
        // Somente solicita cancelamento ao PEN se processo ainda não estiver cancelado
      if(!in_array($numSituacaoAtual, [ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_CANCELADO_AUTOMATICAMENTE, ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_CANCELADO])) {
          $this->objProcessoEletronicoRN->cancelarTramite($tramite->IDT);
      }
    }

      //Desbloqueia o processo
      ProcessoEletronicoRN::desbloquearProcesso($dblIdProcedimento);

    if(is_object($objPenBlocoProcessoDTO)) {
        // Atualizar aqui PenBlocoProcessoDTO PenBlocoProcessoRN
        $objPenBlocoProcessoDTO->setDblIdProtocolo($dblIdProcedimento);
        $objPenBlocoProcessoDTO->setNumIdAndamento(ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_CANCELADO);

        $objPenBlocoProcessoRN = new PenBlocoProcessoRN();
        $objPenBlocoProcessoRN->alterar($objPenBlocoProcessoDTO);
    }

      // Cancelmento de tramite do processo no MOD_PEN
    if(isset($objTramiteDTO)) {
        $objDTOFiltro = new TramiteDTO();
        $objDTOFiltro->setNumIdTramite($tramite->IDT);
        $objDTOFiltro->setNumMaxRegistrosRetorno(1);
        $objDTOFiltro->setOrdNumIdTramite(InfraDTO::$TIPO_ORDENACAO_DESC);
        $objDTOFiltro->retNumIdTramite();
        $objDTOFiltro->retStrNumeroRegistro();

        $objTramiteBD = new TramiteBD($this->getObjInfraIBanco());
        $objTramiteDTO = $objTramiteBD->consultar($objDTOFiltro);

        $objTramiteDTO->setNumIdAndamento(ProcessoEletronicoRN::$STA_SITUACAO_TRAMITE_CANCELADO);
        $objTramiteDTO = $objTramiteBD->alterar($objTramiteDTO);
    }

      //Cria o Objeto que registrar a Atividade de cancelamento
      $objAtividadeDTO = new AtividadeDTO();
      $objAtividadeDTO->setDblIdProtocolo($dblIdProcedimento);
      $objAtividadeDTO->setNumIdUnidade(SessaoSEI::getInstance()->getNumIdUnidadeAtual());
      $objAtividadeDTO->setNumIdTarefa(ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_TRAMITE_CANCELADO));

      //Seta os atributos do tamplate de descrio dessa atividade
      $objAtributoAndamentoDTOHora = new AtributoAndamentoDTO();
      $objAtributoAndamentoDTOHora->setStrNome('DATA_HORA');
      $objAtributoAndamentoDTOHora->setStrIdOrigem(null);
      $objAtributoAndamentoDTOHora->setStrValor(date('d/m/Y H:i'));

      $objAtributoAndamentoDTOUser = new AtributoAndamentoDTO();
      $objAtributoAndamentoDTOUser->setStrNome('USUARIO');
      $objAtributoAndamentoDTOUser->setStrIdOrigem(null);
      $objAtributoAndamentoDTOUser->setStrValor(SessaoSEI::getInstance()->getStrNomeUsuario());

      $objAtividadeDTO->setArrObjAtributoAndamentoDTO([$objAtributoAndamentoDTOHora, $objAtributoAndamentoDTOUser]);

      $objAtividadeRN = new AtividadeRN();
      $objAtividadeRN->gerarInternaRN0727($objAtividadeDTO);

      $objProcessoEletronicoRN = new ProcessoEletronicoRN();
      $objProcessoEletronicoRN->validarProcessoRecusaCancelamento($dblIdProcedimento);
  }

    /**
     * Verifica se o processo se encontra em expedio
     *
     * @param  integer $parNumIdProcedimento
     * @return boolean|object
     */
  public function verificarProcessoEmExpedicao($parNumIdProcedimento)
    {
      $objProcedimentoDTO = new ProcedimentoDTO();
      $objProcedimentoDTO->setDblIdProcedimento($parNumIdProcedimento);
      $objProcedimentoDTO->retStrStaEstadoProtocolo();
      $objProcedimentoDTO->retDblIdProcedimento();

      $objProcedimentoRN = new ProcedimentoRN();
      $objProcedimentoDTO = $objProcedimentoRN->consultarRN0201($objProcedimentoDTO);


    if($objProcedimentoDTO && $objProcedimentoDTO->getStrStaEstadoProtocolo() == ProtocoloRN::$TE_PROCEDIMENTO_BLOQUEADO) {

        $objAtividadeDTO = new AtividadeDTO();
        $objAtividadeDTO->setDblIdProtocolo($objProcedimentoDTO->getDblIdProcedimento());
        $objAtividadeDTO->setNumIdTarefa(
            [ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_EXPEDIDO), ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_RECEBIDO), ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_TRAMITE_CANCELADO), ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_TRAMITE_RECUSADO), ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_TRAMITE_EXTERNO), ProcessoEletronicoRN::obterIdTarefaModulo(ProcessoEletronicoRN::$TI_PROCESSO_ELETRONICO_PROCESSO_ABORTADO)],
            InfraDTO::$OPER_IN
        );
        $objAtividadeDTO->setNumMaxRegistrosRetorno(1);
        $objAtividadeDTO->setOrdDthAbertura(InfraDTO::$TIPO_ORDENACAO_DESC);
        $objAtividadeDTO->retNumIdUnidade();
        $objAtividadeDTO->retNumIdAtividade();
        $objAtividadeDTO->retNumIdTarefa();

        $objAtividadeRN = new AtividadeRN();
        $arrAtividadeDTO = (array) $objAtividadeRN->listarRN0036($objAtividadeDTO);

      if($arrAtividadeDTO) {
        return $arrAtividadeDTO[0];
      }else{
        return false;
      }
    }else{
        return false;
    }
  }


  public function consultaUnidadePk($idUnidade)
    {

      $objUnidadeDTO = new UnidadeDTO();
      $objUnidadeDTO->setNumIdUnidade($idUnidade);
      $objUnidadeDTO->retTodos();

      return $this->objUnidadeRN->consultarRN0125($objUnidadeDTO);
  }

  public function consultaUsuarioPk($idUsuario)
    {

      $objUsuarioDTO = new UsuarioDTO();
      $objUsuarioDTO->setNumIdUsuario($idUsuario);
      $objUsuarioDTO->retTodos();

      return $this->objUsuarioRN->consultarRN0489($objUsuarioDTO);
  }

  public function consultarProtocoloPk($idPrtocedimento)
    {

      $idPrtocedimento = (int)$idPrtocedimento;
      $objProtocoloDTO = new ProtocoloDTO();
      $objProtocoloDTO->setDblIdProtocolo($idPrtocedimento);
      $objProtocoloDTO->retTodos();

      $objProtocoloDTO = $this->objProtocoloRN->consultarRN0186($objProtocoloDTO);
      $objProtocoloDTO->UnidadeGeradora = $this->consultaUnidadePk($objProtocoloDTO->getNumIdUnidadeGeradora());
      $objProtocoloDTO->UsuarioCriador = $this->consultaUsuarioPk($objProtocoloDTO->getNumIdUsuarioGerador());
      $objProtocoloDTO->Documentos = $this->consultaDocumentosProcesso($idPrtocedimento);

      return $objProtocoloDTO;
  }


  public function consultaDocumentosProcesso($idPrtocedimento)
    {
      $documentoDTO = new DocumentoDTO();
      $documentoDTO->setDblIdProcedimento($idPrtocedimento);
      $documentoDTO->retTodos();
      return $this->objDocumentoRN->listarRN0008($documentoDTO);
  }


  protected function consultarTramitesAnteriores($parStrNumeroRegistro)
    {
      // consultarTramites() devolve apenas o primeiro (mais antigo) tramite do NRE. Para identificar o ultimo
      // tramite e preciso consultar todos.
      return isset($parStrNumeroRegistro) ? $this->objProcessoEletronicoRN->consultarTramitesTodos(null, $parStrNumeroRegistro) : null;
  }

  protected function necessitaCancelamentoTramiteAnterior($parArrTramitesAnteriores)
    {
    if(!empty($parArrTramitesAnteriores) && is_array($parArrTramitesAnteriores)) {
        $objUltimoTramite = ProcessoEletronicoRN::obterTramiteMaisRecente($parArrTramitesAnteriores);
      if(!is_null($objUltimoTramite) && $objUltimoTramite->situacaoAtual == ProcessoeletronicoRN::$STA_SITUACAO_TRAMITE_INICIADO) {
        return $objUltimoTramite;
      }
    }
      return null;
  }

  /**
   * Cancela, antes de um novo envio, os envios interrompidos do processo para a mesma unidade de destino
   *
   * Envio interrompido e o tramite na situacao 1 (Iniciado): o Tramita GOV.BR aceitou os metadados, mas os
   * componentes digitais nao foram enviados (queda do servidor, erro fatal do PHP, falha de comunicacao em que o
   * proprio cancelamento tambem falhou). Como a transacao local e desfeita, nao ha registro local do tramite e o
   * "Cancelar tramite" da tela nao o alcanca. O tramite pode estar no NRE do envio (processo recebido) ou em outro
   * (processo nunca recebido, cujo reenvio gera NRE novo). Sem o cancelamento, o novo envio no mesmo NRE e recusado
   * (erro 0044) e, em NRE novo, o anterior fica pendurado.
   *
   * Somente sao cancelados tramites deste orgao (qualquer unidade mapeada no modulo, no repositorio de estruturas
   * do orgao) para a unidade de destino do envio: o envio interrompido pode ter partido de outra unidade, antes de o
   * processo ser tramitado internamente para a unidade que agora o envia.
   * A falha no cancelamento nao impede o envio, que possui seu proprio tratamento de falhas.
   *
   * @param  ProcedimentoDTO $objProcedimentoDTO Processo a ser enviado
   * @param  string|null $strNumeroRegistro NRE usado no envio
   * @param  ExpedirProcedimentoDTO $objExpedirProcedimentoDTO Dados do envio (origem e destino)
   * @return void
   */
  protected function cancelarTramitesInterrompidos(ProcedimentoDTO $objProcedimentoDTO, $strNumeroRegistro, ExpedirProcedimentoDTO $objExpedirProcedimentoDTO)
    {
      $strProtocoloFormatado = $objProcedimentoDTO->getStrProtocoloProcedimentoFormatado();
    try {
        $arrNumeroRegistro = $this->objProcessoEletronicoRN->listarNumerosRegistroProcedimento($objProcedimentoDTO->getDblIdProcedimento());
      if(!InfraString::isBolVazia($strNumeroRegistro)) {
          $arrNumeroRegistro[] = $strNumeroRegistro;
      }

        //Estruturas de todas as unidades deste orgao mapeadas no modulo
        $objPenUnidadeDTO = new PenUnidadeDTO();
        $objPenUnidadeDTO->retNumIdUnidadeRH();
        $arrNumIdEstruturaOrigem = InfraArray::converterArrInfraDTO((new GenericoBD($this->getObjInfraIBanco()))->listar($objPenUnidadeDTO), 'IdUnidadeRH');
        $arrNumIdEstruturaOrigem[] = $objExpedirProcedimentoDTO->getNumIdUnidadeOrigem();

        $arrObjTramite = $this->objProcessoEletronicoRN->listarTramitesInterrompidos(
            $strProtocoloFormatado,
            $arrNumeroRegistro,
            $arrNumIdEstruturaOrigem,
            $objExpedirProcedimentoDTO->getNumIdRepositorioOrigem(),
            $objExpedirProcedimentoDTO->getNumIdUnidadeDestino(),
            $objExpedirProcedimentoDTO->getNumIdRepositorioDestino()
        );
    } catch (\Exception $e) {
        LogSEI::getInstance()->gravar('Falha ao consultar envios interrompidos do processo ' . $strProtocoloFormatado . '. Detalhes: ' . $e->getMessage(), InfraLog::$AVISO);
        return;
    }

    foreach ($arrObjTramite as $objTramite) {
      try {
          $this->objProcessoEletronicoRN->cancelarTramite($objTramite->IDT);
          $this->gravarLogDebug(sprintf('Envio interrompido cancelado antes do novo envio do processo %s: IDT %s, NRE %s', $strProtocoloFormatado, $objTramite->IDT, $objTramite->NRE), 2);
      } catch (\Exception $e) {
          LogSEI::getInstance()->gravar('Falha ao cancelar o envio interrompido (IDT ' . $objTramite->IDT . ') do processo ' . $strProtocoloFormatado . '. Detalhes: ' . $e->getMessage(), InfraLog::$AVISO);
      }
    }
  }


    /**
     * Recupera lista de tarjas de assinaturas aplicadas ao documento em seu formato HTML
     *
     * Este método foi baseado na implementação presente em AssinaturaRN::montarTarjas.
     * Devido a estrutura interna do SEI, não existe uma forma de reaproveitar as regras de montagem de tarjas
     * de forma individual, restando como última alternativa a reprodução das regras até que esta seja encapsulado pelo core do SEI
     *
     * @return array
     */
  protected function listarTarjasHTMLConectado(DocumentoDTO $objDocumentoDTO)
    {
    try {

        $arrResposta = [];

        $objAssinaturaDTO = new AssinaturaDTO();
        $objAssinaturaDTO->retStrNome();
        $objAssinaturaDTO->retNumIdAssinatura();
        $objAssinaturaDTO->retNumIdTarjaAssinatura();
        $objAssinaturaDTO->retStrTratamento();
        $objAssinaturaDTO->retStrStaFormaAutenticacao();
        $objAssinaturaDTO->retStrNumeroSerieCertificado();
        $objAssinaturaDTO->retDthAberturaAtividade();
        $objAssinaturaDTO->setDblIdDocumento($objDocumentoDTO->getDblIdDocumento());
        $objAssinaturaDTO->setOrdNumIdAssinatura(InfraDTO::$TIPO_ORDENACAO_ASC);

        $arrObjAssinaturaDTO = $this->objAssinaturaRN->listarRN1323($objAssinaturaDTO);

      if (count($arrObjAssinaturaDTO)) {
        $objTarjaAssinaturaDTO = new TarjaAssinaturaDTO();
        $objTarjaAssinaturaDTO->setBolExclusaoLogica(false);
        $objTarjaAssinaturaDTO->retNumIdTarjaAssinatura();
        $objTarjaAssinaturaDTO->retStrStaTarjaAssinatura();
        $objTarjaAssinaturaDTO->retStrTexto();
        $objTarjaAssinaturaDTO->retStrLogo();
        $objTarjaAssinaturaDTO->setNumIdTarjaAssinatura(array_unique(InfraArray::converterArrInfraDTO($arrObjAssinaturaDTO, 'IdTarjaAssinatura')), InfraDTO::$OPER_IN);

        $objTarjaAssinaturaRN = new TarjaAssinaturaRN();
        $arrObjTarjaAssinaturaDTO = InfraArray::indexarArrInfraDTO($objTarjaAssinaturaRN->listar($objTarjaAssinaturaDTO), 'IdTarjaAssinatura');

        foreach ($arrObjAssinaturaDTO as $objAssinaturaDTO) {
          if (!isset($arrObjTarjaAssinaturaDTO[$objAssinaturaDTO->getNumIdTarjaAssinatura()])) {
            throw new InfraException('Módulo do Tramita: Tarja associada com a assinatura "' . $objAssinaturaDTO->getNumIdAssinatura() . '" não encontrada.');
          }

            $objTarjaAutenticacaoDTOAplicavel = $arrObjTarjaAssinaturaDTO[$objAssinaturaDTO->getNumIdTarjaAssinatura()];
            $strTarja = $objTarjaAutenticacaoDTOAplicavel->getStrTexto();
            $strTarja = preg_replace("/@logo_assinatura@/s", '<img alt="logotipo" src="data:image/png;base64,' . $objTarjaAutenticacaoDTOAplicavel->getStrLogo() . '" />', (string) $strTarja);
            $strTarja = preg_replace("/@nome_assinante@/s", (string) $objAssinaturaDTO->getStrNome(), $strTarja);
            $strTarja = preg_replace("/@tratamento_assinante@/s", (string) $objAssinaturaDTO->getStrTratamento(), $strTarja);
            $strTarja = preg_replace("/@data_assinatura@/s", substr($objAssinaturaDTO->getDthAberturaAtividade(), 0, 10), $strTarja);
            $strTarja = preg_replace("/@hora_assinatura@/s", substr($objAssinaturaDTO->getDthAberturaAtividade(), 11, 5), $strTarja);
            $strTarja = preg_replace("/@codigo_verificador@/s", $objDocumentoDTO->getStrProtocoloDocumentoFormatado(), $strTarja);
            $strTarja = preg_replace("/@crc_assinatura@/s", $objDocumentoDTO->getStrCrcAssinatura(), $strTarja);
            $strTarja = preg_replace("/@numero_serie_certificado_digital@/s", (string) $objAssinaturaDTO->getStrNumeroSerieCertificado(), $strTarja);
            $strTarja = preg_replace("/@tipo_conferencia@/s", InfraString::transformarCaixaBaixa($objDocumentoDTO->getStrDescricaoTipoConferencia()), $strTarja);
            $arrResposta[] = EditorRN::converterHTML($strTarja);
        }

        $objTarjaAssinaturaDTO = new TarjaAssinaturaDTO();
        $objTarjaAssinaturaDTO->retStrTexto();
        $objTarjaAssinaturaDTO->setStrStaTarjaAssinatura(TarjaAssinaturaRN::$TT_INSTRUCOES_VALIDACAO);

        $objTarjaAssinaturaDTO = $objTarjaAssinaturaRN->consultar($objTarjaAssinaturaDTO);

        if ($objTarjaAssinaturaDTO != null) {
            $strLinkAcessoExterno = '';
          if (str_contains((string) $objTarjaAssinaturaDTO->getStrTexto(), '@link_acesso_externo_processo@')) {
                $objEditorRN = new EditorRN();
                $strLinkAcessoExterno = $objEditorRN->recuperarLinkAcessoExterno($objDocumentoDTO);
          }
            $strTarja = $objTarjaAssinaturaDTO->getStrTexto();
            $strTarja = preg_replace("/@qr_code@/s", '<img align="center" alt="QRCode Assinatura" title="QRCode Assinatura" src="data:image/png;base64,' . $objDocumentoDTO->getStrQrCodeAssinatura() . '" />', (string) $strTarja);
            $strTarja = preg_replace("/@codigo_verificador@/s", $objDocumentoDTO->getStrProtocoloDocumentoFormatado(), $strTarja);
            $strTarja = preg_replace("/@crc_assinatura@/s", $objDocumentoDTO->getStrCrcAssinatura(), $strTarja);
            $strTarja = preg_replace("/@link_acesso_externo_processo@/s", $strLinkAcessoExterno, $strTarja);
            $arrResposta[] = EditorRN::converterHTML($strTarja);
        }
      }

        return $arrResposta;

    } catch (Exception $e) {
        throw new InfraException('Módulo do Tramita: Erro montando tarja de assinatura.', $e);
    }
  }

  public function setEventoEnvioMetadados(callable $callback)
    {
      $this->fnEventoEnvioMetadados = $callback;
  }

  protected function lancarEventoEnvioMetadados($parNumIdTramite)
    {
    if(isset($this->fnEventoEnvioMetadados)) {
        $evento = $this->fnEventoEnvioMetadados;
        $evento($parNumIdTramite);
    }
  }

}
