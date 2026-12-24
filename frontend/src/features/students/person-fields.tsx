import { Controller, type Control, type FieldValues, type Path, type UseFormRegister, type FieldErrors } from 'react-hook-form'
import { FormField } from '@/components/common/form-field'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { DOCUMENT_TYPES } from './labels'
import { errorAt } from './form-utils'

interface Props<T extends FieldValues> {
  prefix: string
  control: Control<T>
  register: UseFormRegister<T>
  errors: FieldErrors<T>
  documentTypes: string[]
  disabledDocument?: boolean
  onDocumentBlur?: () => void
}

/** Documento y nombres; se usa para el estudiante y para sus acudientes. */
export function PersonNameFields<T extends FieldValues>({ prefix, control, register, errors, documentTypes, disabledDocument, onDocumentBlur }: Props<T>) {
  const p = (f: string) => `${prefix}.${f}` as Path<T>
  const id = (f: string) => `${prefix.replace(/\./g, '-')}-${f}`
  const docNumber = register(p('document_number'))
  return (
    <>
      <FormField id={id('document_type')} label="Tipo de documento" error={errorAt(errors, p('document_type'))}>
        <Controller
          control={control}
          name={p('document_type')}
          render={({ field }) => (
            <Select value={field.value} onValueChange={field.onChange} disabled={disabledDocument}>
              <SelectTrigger id={id('document_type')}><SelectValue /></SelectTrigger>
              <SelectContent>{documentTypes.map((t) => <SelectItem key={t} value={t}>{t} · {DOCUMENT_TYPES[t]}</SelectItem>)}</SelectContent>
            </Select>
          )}
        />
      </FormField>
      <FormField id={id('document_number')} label="Número de documento" error={errorAt(errors, p('document_number'))}>
        <Input id={id('document_number')} inputMode="numeric" disabled={disabledDocument} {...docNumber} onBlur={(e) => { docNumber.onBlur(e); onDocumentBlur?.() }} />
      </FormField>
      <FormField id={id('first_name')} label="Primer nombre" error={errorAt(errors, p('first_name'))}>
        <Input id={id('first_name')} {...register(p('first_name'))} />
      </FormField>
      <FormField id={id('middle_name')} label="Segundo nombre" error={errorAt(errors, p('middle_name'))}>
        <Input id={id('middle_name')} {...register(p('middle_name'))} />
      </FormField>
      <FormField id={id('last_name')} label="Primer apellido" error={errorAt(errors, p('last_name'))}>
        <Input id={id('last_name')} {...register(p('last_name'))} />
      </FormField>
      <FormField id={id('second_last_name')} label="Segundo apellido" error={errorAt(errors, p('second_last_name'))}>
        <Input id={id('second_last_name')} {...register(p('second_last_name'))} />
      </FormField>
    </>
  )
}
