import { useState } from 'react'
import { Controller, type Control, type FieldValues, type Path, type PathValue, type UseFormGetValues, type UseFormRegister, type UseFormSetValue, type FieldErrors } from 'react-hook-form'
import { Info } from 'lucide-react'
import { FormField } from '@/components/common/form-field'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { lookupGuardian } from './api'
import { GUARDIAN_DOCUMENT_TYPES, RELATIONSHIPS } from './labels'
import { errorAt } from './form-utils'
import { PersonNameFields } from './person-fields'

interface Props<T extends FieldValues> {
  prefix: string
  control: Control<T>
  register: UseFormRegister<T>
  errors: FieldErrors<T>
  getValues: UseFormGetValues<T>
  setValue: UseFormSetValue<T>
  editing?: boolean
  showPrimary?: boolean
}

/**
 * Datos del acudiente. Al escribir un documento ya registrado (p. ej. la madre de un hermano),
 * se precargan sus datos y el backend reutiliza la misma persona.
 */
export function GuardianFields<T extends FieldValues>({ prefix, control, register, errors, getValues, setValue, editing, showPrimary = true }: Props<T>) {
  const [found, setFound] = useState<string[] | null>(null)
  const p = (f: string) => `${prefix}.${f}` as Path<T>
  const id = (f: string) => `${prefix.replace(/\./g, '-')}-${f.replace(/\./g, '-')}`

  async function onDocumentBlur() {
    const type = getValues(p('person.document_type')) as string
    const number = (getValues(p('person.document_number')) as string)?.trim()
    if (!number || number.length < 4) return setFound(null)
    try {
      const person = await lookupGuardian(type, number)
      if (!person) return setFound(null)
      for (const f of ['first_name', 'middle_name', 'last_name', 'second_last_name', 'mobile', 'phone', 'email', 'address', 'city'] as const) {
        if (!getValues(p(`person.${f}`))) setValue(p(`person.${f}`), (person[f] ?? '') as PathValue<T, Path<T>>)
      }
      setFound(person.students)
    } catch {
      setFound(null)
    }
  }

  const check = (name: string, label: string) => (
    <div className="flex items-center gap-2">
      <Controller control={control} name={p(name)} render={({ field }) => <Checkbox id={id(name)} checked={!!field.value} onCheckedChange={(v) => field.onChange(v === true)} />} />
      <Label htmlFor={id(name)} className="font-normal">{label}</Label>
    </div>
  )

  return (
    <div className="grid gap-4">
      {found && (
        <p className="bg-muted flex items-start gap-2 rounded-md p-3 text-sm" role="status">
          <Info className="mt-0.5 size-4 shrink-0" />
          {found.length ? `Esta persona ya es acudiente de ${found.join(', ')}. Se vinculará la misma persona.` : 'Esta persona ya está registrada en la institución; se usarán sus datos.'}
        </p>
      )}
      <div className="grid gap-4 sm:grid-cols-2">
        <PersonNameFields prefix={`${prefix}.person`} control={control} register={register} errors={errors} documentTypes={GUARDIAN_DOCUMENT_TYPES} disabledDocument={editing} onDocumentBlur={editing ? undefined : onDocumentBlur} />
        <FormField id={id('relationship')} label="Parentesco" error={errorAt(errors, p('relationship'))}>
          <Controller
            control={control}
            name={p('relationship')}
            render={({ field }) => (
              <Select value={field.value} onValueChange={field.onChange}>
                <SelectTrigger id={id('relationship')}><SelectValue /></SelectTrigger>
                <SelectContent>{Object.entries(RELATIONSHIPS).map(([v, l]) => <SelectItem key={v} value={v}>{l}</SelectItem>)}</SelectContent>
              </Select>
            )}
          />
        </FormField>
        <FormField id={id('person.mobile')} label="Celular" error={errorAt(errors, p('person.mobile'))}>
          <Input id={id('person.mobile')} inputMode="tel" {...register(p('person.mobile'))} />
        </FormField>
        <FormField id={id('person.email')} label="Correo" error={errorAt(errors, p('person.email'))}>
          <Input id={id('person.email')} type="email" {...register(p('person.email'))} />
        </FormField>
        <FormField id={id('person.phone')} label="Teléfono fijo" error={errorAt(errors, p('person.phone'))}>
          <Input id={id('person.phone')} inputMode="tel" {...register(p('person.phone'))} />
        </FormField>
        <FormField id={id('person.address')} label="Dirección" error={errorAt(errors, p('person.address'))}>
          <Input id={id('person.address')} {...register(p('person.address'))} />
        </FormField>
        <FormField id={id('occupation')} label="Ocupación" error={errorAt(errors, p('occupation'))}>
          <Input id={id('occupation')} {...register(p('occupation'))} />
        </FormField>
      </div>
      <div className="grid gap-2 sm:grid-cols-2">
        {showPrimary && check('is_primary', 'Acudiente principal (recibe las comunicaciones)')}
        {check('lives_with_student', 'Vive con el estudiante')}
        {check('can_pick_up', 'Autorizado para recoger al estudiante')}
        {check('is_financial_responsible', 'Responsable económico')}
      </div>
    </div>
  )
}
