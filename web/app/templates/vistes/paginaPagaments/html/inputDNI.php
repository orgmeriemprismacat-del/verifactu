<?php
   $missatge = "<div class='d-flex flex-column flex-md-row align-items-start justify-content-center prisma-payment-document-row'>
      <div class='col-12 col-md-6 px-0 pr-md-2'>
         <div class='form-group field-wrap position-relative w-100'>
            <div id='prisma-document-type-label' class='prisma-payment-document-label'>Tipus de document <span class='req'>*</span></div>
            <div id='doc' role='button' tabindex='0' aria-labelledby='prisma-document-type-label' aria-haspopup='listbox' aria-controls='prisma-document-options' aria-expanded='false' class='select d-flex flex-column justify-content-center w-100 position-relative m-0' style='margin-top:0!important'>
               <span class='element-selected font-weight-normal w-100'>NIF/NIE</span>
               <ul id='prisma-document-options' role='listbox' class='select-list position-absolute ' style='display: none;'>
               <li class='border-bottom m-0' role='option' tabindex='-1' aria-selected='true' id='doc-dni'><a href='#'>NIF/NIE</a></li>
               <li class='border-bottom m-0' role='option' tabindex='-1' aria-selected='false' id='doc-passaport'><a href='#'>Passaport o altre document</a></li>
               </ul><i class='fa triangle-inferior fa-angle-down position-absolute'></i>
            </div>
         </div>
      </div>

      <div class='col-12 col-md-6 px-0 pl-md-2' id='input_doc'>
         ".$input."
      </div>
   </div>";
?>
